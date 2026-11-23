<?php
// src/Ledger/JournalService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal of a person's date names the date it is held to and is thrown
// to code, caught by the dispatch envelope or logged; none is written
// into HTML.

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\JournalLine;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * The only writer of journal entries (LEDGER.md 3.2). post() refuses
 * a draft that is not balanced by construction: fewer than two lines,
 * a line with both sides or neither, a zero line, a currency that is
 * not the draft's, an unknown account, an archived one on anything
 * but a reversal, a closing or an opening entry, an unknown kind or
 * date, and a
 * date on or before the lock date unless the draft is movable, in
 * which case the entry takes the first open day and keeps the
 * intended date in original_date (POSTING.md 5). A manual entry is
 * also held between the Books start date and the end of the next
 * fiscal year; the engine's postings follow their documents and never
 * meet that rule. The entry, its lines and the month's period row are
 * written in one Transaction::run(), which joins a caller's open
 * transaction. reverse() builds the cancelling entry with every side
 * swapped and posts it the same way, on the date a person chose or,
 * for the engine, the original's; a tax line keeps its part and its
 * taxable amount across the swap, so a reversal takes back what the
 * entry reported (modules/taxes.md 3), and a line on Accounts
 * Receivable or Accounts Payable keeps the document it names, so a
 * reversal cancels its entry per document as it does per account
 * (modules/reports.md 3). Neither method records the
 * action that made the entry; the caller does, with what it knows
 * (the source and its revision, or the person), except the reversal,
 * which is recorded here so no reversal goes unlogged.
 */
final class JournalService
{
    /** The widest line an entry takes: the widest amount a CRM document's DECIMAL(12,2) columns hold. */
    public const LINE_CEILING = '9999999999.99';

    /** An entry whose debits reach this asks the ledger's whole total first (validateSize()). */
    private const LARGE_ENTRY = '1000000.00';

    private AccountRepository $accounts;
    private PeriodService $periods;

    /** @var array<int, Account> */
    private array $loaded = [];

    public function __construct(?PeriodService $periods = null)
    {
        $this->accounts = new AccountRepository();
        $this->periods  = $periods ?? new PeriodService();
    }

    // -- Writing

    public function post(EntryDraft $draft): JournalEntry
    {
        $this->validate($draft);

        $entryDate    = $draft->entryDate;
        $originalDate = null;
        $lockDate     = $this->periods->lockDate();

        if ($lockDate !== null && $entryDate <= $lockDate) {
            if (!$draft->movable) {
                Log::debug('[af] refused: ' . $draft->kind . ' entry dated ' . $entryDate . ' is on or before the lock date ' . $lockDate);
                throw new LedgerException('The entry date is on or before the lock date.');
            }

            $originalDate = $entryDate;
            $entryDate    = $this->periods->firstOpenDay();
        }

        return Transaction::run(function () use ($draft, $entryDate, $originalDate): JournalEntry {
            $entry                = new JournalEntry();
            $entry->entry_date    = $entryDate;
            $entry->original_date = $originalDate;
            $entry->kind          = $draft->kind;
            $entry->memo          = $draft->memo === null ? null : mb_substr($draft->memo, 0, 255);
            $entry->reverses_id   = $draft->reversesId;
            $entry->currency      = $draft->currency;
            $entry->exchange_rate = $draft->exchangeRate;
            $entry->created_by    = $draft->createdBy;

            if (!$entry->save()) {
                throw new LedgerException('The journal entry could not be written.');
            }

            foreach ($draft->lines as $index => $line) {
                $row                   = new JournalLine();
                $row->entry_id         = $entry->id;
                $row->account_id       = $line->accountId;
                $row->debit            = ($line->debit ?? $this->zero($draft))->toDecimal();
                $row->credit           = ($line->credit ?? $this->zero($draft))->toDecimal();
                $row->description      = $line->description === null ? null : mb_substr($line->description, 0, 255);
                $row->client_ref       = $line->clientRef;
                $row->job_ref          = $line->jobRef;
                $row->item_ref         = $line->itemRef;
                $row->vendor_id        = $line->vendorId;
                $row->tax_component_id = $line->taxComponentId;
                $row->tax_base         = $line->taxBase?->toDecimal();
                $row->doc_type         = $line->namesDocument() ? $line->docType : null;
                $row->doc_id           = $line->namesDocument() ? $line->docId : null;
                $row->sort_order       = $index;

                if (!$row->save()) {
                    throw new LedgerException('A journal line could not be written.');
                }
            }

            $this->periods->ensure($entryDate);

            $posted = JournalEntry::find((int) $entry->id);
            if (!$posted instanceof JournalEntry) {
                throw new LedgerException('The journal entry could not be read back.');
            }

            return $posted;
        });
    }

    /**
     * A new entry of kind reversal, every side swapped and reverses_id
     * set. With no $date (the engine, a reopen, a replaced opening
     * entry) it is dated the original entry's date, or the first open
     * day when that is locked. A $date a person chose is held to the
     * original's date at the earliest and the end of the next fiscal
     * year at the latest, and is refused rather than moved when it is
     * locked; an entry a reconciled statement line names is refused
     * until the reconciliation is reopened (modules/banking.md 5).
     * Recorded against the reversal as ACTION_REVERSED; $meta joins the
     * log row (the poster adds the source and revision).
     */
    public function reverse(JournalEntry $entry, string $memo, ?int $actorId = null, array $meta = [], ?string $date = null): JournalEntry
    {
        if ($entry->isReversed()) {
            Log::debug('[af] refused: ' . $entry->reference . ' is already reversed');
            throw new LedgerException('The entry is already reversed.');
        }

        // An entry a reconciled statement line names stands until the
        // reconciliation is reopened (modules/banking.md 5).
        $bankLines = new BankLineRepository();
        if ($bankLines->isReconciledEntry((int) $entry->id)) {
            Log::debug('[af] refused: ' . $entry->reference . ' is named by a reconciled statement line');
            throw new LedgerException($bankLines->reconciledSentence((int) ($bankLines->reconciliationIdForEntry((int) $entry->id) ?? 0)));
        }

        $lines = $entry->lines();
        if ($lines === []) {
            throw new LedgerException('The entry has no lines to reverse.');
        }

        if ($date !== null) {
            $this->validateReversalDate($entry, $date);
        }

        $draft = new EntryDraft(
            kind:       JournalEntry::KIND_REVERSAL,
            entryDate:  $date ?? (string) $entry->entry_date,
            currency:   (string) $entry->currency,
            memo:       $memo,
            createdBy:  $actorId,
            movable:    $date === null,
            reversesId: (int) $entry->id,
        );

        foreach ($lines as $line) {
            $currency = (string) $entry->currency;
            $debit    = $line->debit($currency);
            $credit   = $line->credit($currency);

            $draft->add(new LineDraft(
                (int) $line->account_id,
                $credit->isZero() ? null : $credit,
                $debit->isZero() ? null : $debit,
                $line->description === null ? null : (string) $line->description,
                $line->client_ref === null ? null : (int) $line->client_ref,
                $line->job_ref === null ? null : (int) $line->job_ref,
                $line->item_ref === null ? null : (int) $line->item_ref,
                $line->vendor_id === null ? null : (int) $line->vendor_id,
                $line->tax_component_id === null ? null : (int) $line->tax_component_id,
                $line->taxBase($currency),
                $line->docType(),
                $line->docId(),
            ));
        }

        return Transaction::run(function () use ($draft, $entry, $actorId, $meta): JournalEntry {
            $reversal = $this->post($draft);

            LedgerActivityLog::recordFor(
                $reversal,
                LedgerActivityLog::ACTION_REVERSED,
                'Reversed ' . $entry->reference,
                ['reverses' => (string) $entry->reference] + $meta,
                $actorId
            );

            return $reversal;
        });
    }

    // -- Validation

    private function validate(EntryDraft $draft): void
    {
        if (!in_array($draft->kind, JournalEntry::KINDS, true)) {
            Log::debug('[af] refused: unknown entry kind ' . $draft->kind);
            throw new LedgerException('The entry type is not one the ledger knows.');
        }

        if (!self::isDate($draft->entryDate)) {
            Log::debug('[af] refused: entry date ' . $draft->entryDate . ' is not a date');
            throw new LedgerException('The entry date is not a valid date.');
        }

        if ($draft->kind === JournalEntry::KIND_MANUAL) {
            $this->validateManualDate($draft->entryDate);
        }

        if (count($draft->lines) < 2) {
            Log::debug('[af] refused: ' . count($draft->lines) . ' line(s) on a ' . $draft->kind . ' entry dated ' . $draft->entryDate);
            throw new LedgerException('An entry needs at least two lines.');
        }

        foreach ($draft->lines as $index => $line) {
            if (($line->debit === null) === ($line->credit === null)) {
                Log::debug('[af] refused: line ' . $index . ' carries both sides or neither');
                throw new LedgerException('A line carries either a debit or a credit.');
            }

            $amount = $line->amount();
            if ($amount->isZero() || $amount->isNegative()) {
                Log::debug('[af] refused: line ' . $index . ' is zero or negative');
                throw new LedgerException('A line amount is zero or negative.');
            }

            if ($amount->currency() !== strtoupper($draft->currency)) {
                Log::debug('[af] refused: line ' . $index . ' is in ' . $amount->currency() . ', the entry in ' . $draft->currency);
                throw new LedgerException('A line is not in the entry\'s currency.');
            }

            // An unnamed draft, the row Add New makes before its first
            // save, is no account yet: no chart or picker shows it, and
            // a line on it stood where nobody could see it (security
            // pass 5, R1 S1).
            $account = $this->account($line->accountId);
            if ($account === null || $account->isDraft()) {
                Log::debug('[af] refused: line ' . $index . ' names account ' . $line->accountId . ', which does not exist');
                throw new LedgerException('A line names an account that does not exist.');
            }
            // A reversal or a closing entry settles history the account
            // already holds, and the opening entry carries an archived
            // account's standing figure forward (PeriodService guards
            // that), so these may name an archived account; a new manual
            // or automatic entry may not (LEDGER.md 3.2).
            if ($account->isArchived() && !in_array($draft->kind, [JournalEntry::KIND_REVERSAL, JournalEntry::KIND_CLOSING, JournalEntry::KIND_OPENING], true)) {
                Log::debug('[af] refused: line ' . $index . ' names the archived account ' . (int) $account->id);
                throw new LedgerException('A line names an archived account.');
            }
        }

        $debits  = $draft->debits();
        $credits = $draft->credits();
        if ($debits->compare($credits) !== 0) {
            Log::debug('[af] refused: debits and credits differ on a ' . $draft->kind . ' entry dated ' . $draft->entryDate);
            throw new LedgerException('The entry does not balance.');
        }

        $this->validateSize($draft, $debits);
    }

    /**
     * The books stay readable. Every sum a page or a report reads, an
     * account's debits or credits or a statement's total, is a Money,
     * which holds what a DECIMAL(14,2) column holds and throws past it.
     * A line is held to LINE_CEILING, the widest amount a CRM document
     * carries, so nothing a document posts is refused; and an entry of
     * LARGE_ENTRY or more asks the ledger's whole debit total first,
     * since that total is the widest sum there is (credits equal it).
     * Until pass 5 of the security review one expense of
     * 999,999,999,999.99 was taken, the account sums passed twelve
     * digits, and the Accounting page, the statements, Banking and the
     * dashboard stopped for good: a reversal adds to the other column.
     */
    private function validateSize(EntryDraft $draft, Money $debits): void
    {
        $ceiling = Money::fromDecimal(self::LINE_CEILING, $draft->currency);
        foreach ($draft->lines as $index => $line) {
            if ($line->amount()->compare($ceiling) > 0) {
                Log::debug('[af] refused: line ' . $index . ' is above the ceiling');
                throw new LedgerException('A line is more than ' . FormatUtils::currency(self::LINE_CEILING, $draft->currency) . ', the most one amount may be.');
            }
        }

        if ($debits->compare(Money::fromDecimal(self::LARGE_ENTRY, $draft->currency)) < 0) {
            return;
        }

        try {
            Money::fromDecimal((new JournalLineRepository())->totalDebits(), $draft->currency)->plus($debits);
        } catch (\OverflowException) {
            Log::debug('[af] refused: an entry would take the ledger past the widest total it can read');
            throw new LedgerException('This entry would take the books past the largest total they can hold. Check the amounts.');
        }
    }

    /**
     * A person's entry stays inside the books: nothing before the
     * Books start date, which the opening balances stand for, and
     * nothing after the end of the next fiscal year.
     */
    private function validateManualDate(string $date): void
    {
        $start = $this->periods->booksStartDate();
        if ($start !== null && $date < $start) {
            Log::debug('[af] refused: manual entry dated ' . $date . ' is before the Books start date ' . $start);
            throw new LedgerException('The entry date is before the Books start date, ' . FormatUtils::date($start) . '. What came before it belongs in the opening balances.');
        }

        $latest = $this->periods->latestEntryDate();
        if ($date > $latest) {
            Log::debug('[af] refused: manual entry dated ' . $date . ' is after ' . $latest);
            throw new LedgerException('The entry date is after ' . FormatUtils::date($latest) . ', the end of next fiscal year. Check the year.');
        }
    }

    private function validateReversalDate(JournalEntry $entry, string $date): void
    {
        if (!self::isDate($date)) {
            throw new LedgerException('The reversal date is not a valid date.');
        }

        $original = (string) $entry->entry_date;
        if ($date < $original) {
            Log::debug('[af] refused: reversal of ' . $entry->reference . ' dated ' . $date . ', before the entry\'s ' . $original);
            throw new LedgerException('A reversal is dated on or after the entry it reverses, ' . FormatUtils::date($original) . '.');
        }

        $latest = $this->periods->latestEntryDate();
        if ($date > $latest) {
            Log::debug('[af] refused: reversal of ' . $entry->reference . ' dated ' . $date . ', after ' . $latest);
            throw new LedgerException('The reversal date is after ' . FormatUtils::date($latest) . ', the end of next fiscal year. Check the year.');
        }
    }

    private function account(int $id): ?Account
    {
        if (!array_key_exists($id, $this->loaded)) {
            $account            = $this->accounts->find($id);
            $this->loaded[$id] = $account instanceof Account ? $account : null;
        }

        return $this->loaded[$id];
    }

    private function zero(EntryDraft $draft): Money
    {
        return Money::ofMinor(0, $draft->currency);
    }

    /** A real calendar date in Y-m-d. */
    public static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
