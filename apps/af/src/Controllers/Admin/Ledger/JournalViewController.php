<?php
// src/Controllers/Admin/Ledger/JournalViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Handlers\JournalEntryHandler;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Controllers\Admin\Abstract\AbstractViewController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The read-only entry (modules/ledger.md 4, LEDGER.md 8): the
 * reference and dates, the kind, the memo, the document behind it
 * through core's short-link router or, for a Books document, its own
 * page, every time on the site's clock, the lines with their account and
 * client (the client resolved through Party at render time, never
 * copied), the reversal it cancels or is cancelled by, and the
 * activity beside the lines. One action, Reverse, through
 * JournalEntryHandler, on a date the person picks; an automatic entry
 * follows its document and offers none. Receipts attach under the
 * lines through core's attachments section, which writes the files
 * table and never the entry. The credit note view is the mould.
 */
class JournalViewController extends AbstractViewController
{
    protected function modelClass(): string
    {
        return JournalEntry::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.ledger.journal-view';
    }

    protected function pageTitle(): string
    {
        return 'Journal Entry';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-journal-view';
    }

    protected function backSlug(): string
    {
        return 'tssg-accounting';
    }

    protected function resolveBackUrl(AbstractModel $model): string
    {
        return admin_url('admin.php?page=tssg-accounting&tab=journal');
    }

    protected function modelLabel(): string
    {
        return 'Journal entry';
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var JournalEntry $model */
        $query      = new LedgerQuery();
        $currency   = (string) $model->currency;
        $lines      = $model->lines();
        $accounts   = $this->accountsOf($lines);
        $party      = Apps::provider(Party::class);
        $parties    = [];
        $rows       = [];
        $debits     = $model->total();
        $credits    = $debits;

        foreach ($lines as $line) {
            $clientRef = (int) ($line->client_ref ?? 0);
            if ($clientRef > 0 && !array_key_exists($clientRef, $parties)) {
                $parties[$clientRef] = $party instanceof Party ? $party->find($clientRef) : null;
            }

            $account = $accounts[(int) $line->account_id] ?? null;
            $debit   = $line->debit($currency);
            $credit  = $line->credit($currency);
            $dims    = [];
            if (!empty($line->job_ref)) {
                $dims[] = 'Job ' . $this->jobLabel($clientRef, (int) $line->job_ref);
            }
            if (!empty($line->vendor_id)) {
                $dims[] = 'Vendor ' . $this->vendorName((int) $line->vendor_id);
            }
            if (!empty($line->tax_component_id)) {
                $dims[] = $this->taxPartLabel((int) $line->tax_component_id, $line->taxBase($currency), $query);
            }

            $rows[] = [
                'account'     => $account instanceof Account ? (string) $account->name : 'Account ' . (int) $line->account_id,
                'code'        => $account instanceof Account ? (string) ($account->code ?? '') : '',
                'description' => (string) ($line->description ?? ''),
                'client'      => $clientRef > 0 ? ($parties[$clientRef]?->displayName ?? 'Client ' . $clientRef) : '',
                'clientUrl'   => $clientRef > 0 && $party instanceof Party ? $party->adminUrl($clientRef) : '',
                'dims'        => implode(', ', $dims),
                'debit'       => $debit->isZero() ? '' : $query->format($debit),
                'credit'      => $credit->isZero() ? '' : $query->format($credit),
            ];
        }

        $posting    = (new PostingRepository())->findByJournalId((int) $model->id);
        $reversedBy = (new JournalEntryRepository())->reversalOf((int) $model->id);
        $reverses   = $model->reverses_id ? JournalEntry::find((int) $model->reverses_id) : null;
        $canReverse = !$model->isReversal()
            && !$reversedBy instanceof JournalEntry
            && $model->kind !== JournalEntry::KIND_CLOSING
            && !$posting instanceof Posting
            && Access::can(Access::CAP_FEATURES);

        return [
            'lines'         => $rows,
            'lineCount'     => count($rows),
            'totals'        => ['debits' => $query->format($debits), 'credits' => $query->format($credits)],
            'dateLabel'     => FormatUtils::date((string) $model->entry_date),
            'intendedLabel' => empty($model->original_date) ? '' : FormatUtils::date((string) $model->original_date),
            'postedLabel'   => $this->timeLabel((string) $model->created_at),
            'source'        => $this->source($model, $posting),
            'reverses'      => $reverses instanceof JournalEntry ? $this->link($reverses) : null,
            'reversedBy'    => $reversedBy instanceof JournalEntry ? $this->link($reversedBy) : null,
            'canReverse'    => $canReverse,
            'reverseNote'   => $this->reverseNote($model, $reversedBy, $posting),
            'reverseDates'  => $canReverse ? $this->reverseDates($model) : [],
            'activity'      => LedgerActivityLog::forModel(JournalEntry::class, (int) $model->id),
        ];
    }

    /**
     * What the Reverse modal's date field starts from: the entry's own
     * date, or the first open day when that date is locked, never
     * before the entry and never past the end of the next fiscal year
     * (JournalService::reverse()).
     *
     * @return array{value: string, min: string, max: string, today: string, entryLabel: string, lockLabel: string}
     */
    private function reverseDates(JournalEntry $model): array
    {
        $periods = new PeriodService();
        $date    = (string) $model->entry_date;
        $lock    = $periods->lockDate();

        return [
            'value'      => $lock !== null && $date <= $lock ? $periods->firstOpenDay() : $date,
            'min'        => $date,
            'max'        => $periods->latestEntryDate(),
            'today'      => current_time('Y-m-d'),
            'entryLabel' => FormatUtils::date($date),
            'lockLabel'  => $lock === null ? '' : FormatUtils::date($lock),
        ];
    }

    /** @return array<int, Account> keyed by id */
    private function accountsOf(array $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            $ids[] = (int) $line->account_id;
        }

        $out = [];
        foreach ((new AccountRepository())->findByIds($ids) as $account) {
            $out[(int) $account->id] = $account;
        }

        return $out;
    }

    /**
     * A moment as "Nov 8, 2026 2:14 PM EST": the site's time zone,
     * named, so the Source line, the Info panel and the activity
     * beside them read on one clock (a posting row's time is moved
     * onto it by Posting::postedAtLocal() first); '' for none.
     */
    private function timeLabel(string $datetime): string
    {
        $datetime = trim($datetime);
        if ($datetime === '' || strtotime($datetime) === false) {
            return '';
        }

        $zone  = wp_timezone();
        $stamp = (new \DateTimeImmutable($datetime, $zone))->getTimestamp();

        return FormatUtils::date($datetime, 'M j, Y g:i A') . ' ' . wp_date('T', $stamp, $zone);
    }

    /**
     * The posting row behind the entry as a label, a link to the
     * document (a CRM one where core's short-link router routes it: an
     * invoice or a credit note by id, a payment through its invoice's
     * reference; a Books one to its own page, a payment's or a
     * credit's to the vendor's), the revision, and for an expense or a
     * bill the receipts attached to the document, since they stay on
     * it and never move to the entry.
     *
     * @return array{label: string, url: string, revision: string, postedAt: string, receipts: string}|null
     */
    private function source(JournalEntry $model, ?Posting $row): ?array
    {
        if (!$row instanceof Posting) {
            return null;
        }

        $type      = (string) $row->source_type;
        $reference = (string) ($row->reference ?? '');

        return [
            'label'    => Posting::sourceLabelFor($type) . ($reference !== '' ? ' ' . $reference : ' ' . (int) $row->source_id),
            'url'      => Posting::documentUrl($type, (int) $row->source_id, $reference),
            'revision' => (string) $row->revision,
            'postedAt' => $this->timeLabel($row->postedAtLocal()),
            'receipts' => $this->receiptsNote($type, (int) $row->source_id),
        ];
    }

    /** "one receipt on the expense", "2 files on the bill", or '' where nothing is attached or the source carries none. */
    private function receiptsNote(string $type, int $sourceId): string
    {
        $files = match ($type) {
            Posting::SOURCE_EXPENSE => RowData::fileCount(Expense::class, $sourceId),
            Posting::SOURCE_BILL    => RowData::fileCount(Bill::class, $sourceId),
            default                 => 0,
        };
        if ($files <= 0) {
            return '';
        }

        if ($type === Posting::SOURCE_EXPENSE) {
            return $files === 1 ? 'one receipt on the expense' : $files . ' receipts on the expense';
        }

        return $files === 1 ? 'one file on the bill' : $files . ' files on the bill';
    }

    /** @return array{reference: string, url: string} */
    private function link(JournalEntry $entry): array
    {
        return [
            'reference' => (string) $entry->reference,
            'url'       => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $entry->id),
        ];
    }

    private function reverseNote(JournalEntry $model, ?JournalEntry $reversedBy, ?Posting $posting): string
    {
        if ($reversedBy instanceof JournalEntry) {
            return 'Reversed by ' . $reversedBy->reference . '. Post a new entry for any further correction.';
        }
        if ($model->isReversal()) {
            return 'A reversal stands as posted. Post a new entry for any further correction.';
        }
        if ($model->kind === JournalEntry::KIND_CLOSING) {
            return 'The closing entry is undone by reopening the year on the Periods tab.';
        }
        if ($posting instanceof Posting) {
            return JournalEntryHandler::automaticNote($posting);
        }

        return 'Reversing is a Works Manager\'s action.';
    }

    /** 'PROJ-000012 Johnson deck (Active)' through Party::jobsFor(), or the id while the job is gone. */
    private function jobLabel(int $clientRef, int $jobRef): string
    {
        foreach ((new PartyJobs())->jobsFor($clientRef) as $job) {
            if ($job->id === $jobRef) {
                return PartyJobs::label($job);
            }
        }

        return (string) $jobRef;
    }

    /** The vendor's name, archived or not, since the line is history; the id while the vendor is gone. */
    private function vendorName(int $vendorId): string
    {
        $vendor = Vendor::find($vendorId);

        return $vendor instanceof Vendor ? $vendor->displayTitle() : (string) $vendorId;
    }

    /**
     * A tax line's part as the Taxes screens name it, with the amount
     * the tax was charged on: "Charleston 9%: Charleston County 3%,
     * on $400.00". The line used to read the part's row number.
     */
    private function taxPartLabel(int $partId, ?Money $base, LedgerQuery $query): string
    {
        $part = TaxRateComponent::find($partId);
        if (!$part instanceof TaxRateComponent) {
            return 'Sales tax';
        }

        $rate  = $part->rate();
        $label = ($rate instanceof TaxRate ? $rate->displayTitle() . ': ' : '') . $part->label();

        return $base instanceof Money ? $label . ', on ' . $query->format($base) : $label;
    }
}
