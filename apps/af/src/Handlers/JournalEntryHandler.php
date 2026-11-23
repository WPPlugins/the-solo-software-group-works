<?php
// src/Handlers/JournalEntryHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Handlers\Traits\ConfirmsFutureDates;
use TSSG\Works\Af\Handlers\Traits\RequiresLiveBooks;
use TSSG\Works\Af\Ledger\EntryDraft;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LineDraft;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Money;

/**
 * The journal's actions (modules/ledger.md 6), a Works Manager's:
 * post a manual entry from the lines the editor sends as one payload
 * and reverse a posted entry with a memo on a date the person picks.
 * The client search a line's dimension uses moved to PartyHandler at
 * the core tier with the Expenses module, the action name unchanged
 * (modules/expenses.md 15, question 14). A date after today needs the
 * person's confirmation (future_ok, ConfirmsFutureDates). The ledger's
 * refusals are LedgerException's literal sentences and are answered as
 * they are; every amount arrives as a decimal string and becomes Money
 * before the service sees it.
 */
final class JournalEntryHandler extends AbstractAjaxHandler
{
    use ConfirmsFutureDates;
    use RequiresLiveBooks;

    /** A decimal amount as the editor sends it: digits and up to two decimals. */
    private const AMOUNT = '/^\d{1,12}(\.\d{1,2})?$/';

    protected static function nonceAction(): string
    {
        return 'tssg_af_journal';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_journal_post'    => 'post',
            'tssg_af_journal_reverse' => 'reverse',
        ];
    }

    // -- Posting

    /**
     * POST: entry_date (Y-m-d), memo, lines[] of number (the card's,
     * for the refusals), account_id, debit, credit, description,
     * client_ref, job_ref and vendor_id. A line with neither side is a
     * blank row and is dropped; a job of another client or an archived
     * vendor holds Post naming the line (modules/expenses.md 4,
     * modules/vendors.md 4); everything else JournalService refuses (a
     * line with both sides, an unbalanced draft, a date on or before
     * the lock date) comes back as its sentence.
     */
    public static function post(): array
    {
        self::requireLiveBooks();

        $date  = self::requireString('entry_date');
        $memo  = trim(self::optionalTextarea('memo'));
        $lines = self::optionalJson('lines');
        $jobs  = new PartyJobs();

        if (!JournalService::isDate($date)) {
            throw new AjaxException('Enter the entry date as a calendar date.');
        }

        self::requireFutureConfirmed($date, 'entry');

        if (!is_array($lines) || $lines === []) {
            throw new AjaxException('Add at least two lines.');
        }

        $currency = Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
        $draft    = new EntryDraft(
            kind:      JournalEntry::KIND_MANUAL,
            entryDate: $date,
            currency:  $currency,
            memo:      $memo === '' ? null : $memo,
            createdBy: get_current_user_id(),
        );

        foreach (array_values($lines) as $index => $line) {
            if (!is_array($line)) {
                continue;
            }

            $debit  = self::amount((string) ($line['debit'] ?? ''));
            $credit = self::amount((string) ($line['credit'] ?? ''));

            if ($debit === null && $credit === null) {
                continue;
            }

            $accountId = (int) ($line['account_id'] ?? 0);
            if ($accountId <= 0) {
                throw new AjaxException('Choose an account on every line that carries an amount.');
            }

            if ($debit !== null && $credit !== null) {
                throw new AjaxException('A line carries either a debit or a credit, not both.');
            }

            $number      = max(1, (int) ($line['number'] ?? $index + 1));
            $description = trim((string) ($line['description'] ?? ''));
            $clientRef   = (int) ($line['client_ref'] ?? 0);
            $jobRef      = (int) ($line['job_ref'] ?? 0);
            $vendorId    = (int) ($line['vendor_id'] ?? 0);

            if ($jobRef > 0 && ($clientRef <= 0 || !$jobs->belongsTo($clientRef, $jobRef))) {
                throw new AjaxException('Line ' . $number . ' names a job of another client.');
            }
            if ($vendorId > 0) {
                $vendor = Vendor::find($vendorId);
                if (!$vendor instanceof Vendor) {
                    throw new AjaxException('Line ' . $number . ' names a vendor that does not exist.');
                }
                if ($vendor->isDraft() || $vendor->isArchived() || $vendor->isDeleted()) {
                    throw new AjaxException('Line ' . $number . ' names an archived vendor.');
                }
            }

            $draft->add(new LineDraft(
                $accountId,
                $debit === null ? null : Money::fromDecimal($debit, $currency),
                $credit === null ? null : Money::fromDecimal($credit, $currency),
                $description === '' ? null : $description,
                $clientRef > 0 ? $clientRef : null,
                $jobRef > 0 ? $jobRef : null,
                null,
                $vendorId > 0 ? $vendorId : null,
            ));
        }

        try {
            $entry = (new JournalService())->post($draft);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        LedgerActivityLog::recordFor(
            $entry,
            LedgerActivityLog::ACTION_MANUAL_POSTED,
            'Posted manual entry ' . $entry->reference,
            ['lines' => count($draft->lines)],
            get_current_user_id()
        );

        return [
            'message'   => 'Posted ' . $entry->reference . '.',
            'reference' => (string) $entry->reference,
            'url'       => self::viewUrl((int) $entry->id),
        ];
    }

    /**
     * POST: entry_id, memo, reversal_date (Y-m-d). A reversal, a
     * reversed entry, the standing closing entry and an automatic
     * entry are refused here with the reason: the close is undone from
     * the Periods tab, and an automatic entry follows its document, so
     * a reversal by hand would leave the ledger out of step with the
     * CRM until the document next changed (POSTING.md, Source of
     * truth). The date is required, so a page from before the date
     * field existed is asked to reload instead of posting on a date
     * the person never saw.
     */
    public static function reverse(): array
    {
        // A reversal is an entry too, and the hold stands in front of
        // every entry written by hand (modules/setup.md 5).
        self::requireLiveBooks();

        $entry = self::requireModel(JournalEntry::class, 'entry_id');
        $memo  = trim(self::requireString('memo'));
        $date  = trim(self::optionalString('reversal_date'));

        if ($memo === '') {
            throw new AjaxException('Say why the entry is reversed.');
        }

        if ($date === '') {
            throw new AjaxException('Reload the page to choose the reversal\'s date.');
        }

        if (!JournalService::isDate($date)) {
            throw new AjaxException('Enter the reversal date as a calendar date.');
        }

        if ($entry->isReversal()) {
            throw new AjaxException('A reversal is not reversed; post a new entry instead.');
        }

        if ($entry->isReversed()) {
            throw new AjaxException('The entry is already reversed.');
        }

        if ($entry->kind === JournalEntry::KIND_CLOSING) {
            throw new AjaxException('A closing entry is undone by reopening the year on the Periods tab.');
        }

        $posting = (new PostingRepository())->findByJournalId((int) $entry->id);
        if ($posting instanceof Posting) {
            throw new AjaxException(self::automaticNote($posting));
        }

        self::requireFutureConfirmed($date, 'reversal');

        // One reversal of an entry: a second request, a double press or
        // a second person, waits and then finds it reversed. Both read
        // isReversed() before either wrote until pass 5 of the security
        // review, and two reversals could stand (R1 S7).
        $lock = 'af_journal_reverse_' . (int) $entry->id;
        if (!Lock::acquire($lock, 60, 15)) {
            throw new AjaxException('This entry is being reversed in another window. Reload the page in a moment.', 409);
        }

        try {
            $entry = JournalEntry::find((int) $entry->id) ?? $entry;
            if ($entry->isReversed()) {
                throw new AjaxException('The entry is already reversed.');
            }

            $reversal = (new JournalService())->reverse($entry, $memo, get_current_user_id(), [], $date);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        } finally {
            Lock::release($lock);
        }

        return [
            'message'   => 'Reversed ' . $entry->reference . ' with ' . $reversal->reference . '.',
            'reference' => (string) $reversal->reference,
            'url'       => self::viewUrl((int) $reversal->id),
        ];
    }

    // -- Helpers

    /**
     * Why an automatic entry offers no Reverse: it follows the
     * document behind it. Shared with the entry page, which shows the
     * same sentence in place of the button.
     */
    public static function automaticNote(Posting $posting): string
    {
        $reference = trim((string) ($posting->reference ?? ''));
        $document  = $reference !== '' ? $reference : 'its document';

        if (in_array((string) $posting->source_type, Posting::DOCUMENT_SOURCES, true)) {
            return 'This entry follows ' . $document . '. Change it in Books and the correction posts on its own.';
        }

        return 'This entry follows ' . $document . '. Change the document in the CRM and Books posts the correction.';
    }

    /** The amount as a decimal string, null for a blank or a zero; a malformed one is refused. */
    private static function amount(string $value): ?string
    {
        $value = str_replace([',', ' '], '', trim($value));

        if ($value === '') {
            return null;
        }

        if (!preg_match(self::AMOUNT, $value)) {
            throw new AjaxException('Enter amounts as numbers with up to two decimals.');
        }

        return Money::fromDecimal($value, 'USD')->isZero() ? null : $value;
    }

    private static function viewUrl(int $entryId): string
    {
        return admin_url('admin.php?page=tssg-journal-view&id=' . $entryId);
    }
}
