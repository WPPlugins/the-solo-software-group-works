<?php
// src/Reports/OpenDocumentsReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\OpenItem;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;

/**
 * A work list of what is still owed today, a row a document, the
 * oldest due first (modules/reports.md 10): Open Invoices on the
 * receivable side, Unpaid Bills on the payable. Both read the legs
 * the agings read (Ledger\OpenItems), as of today, so a list and its
 * aging cannot disagree; the aging is the one to read for another
 * day, for the buckets, and for the entries that name no document.
 * A document past its due date shows the date in the error tone.
 * The screen draws the first SCREEN_LINES documents and says how many
 * there are; the figures over the table and the total under it are
 * the whole list's, and the download carries every document.
 */
abstract class OpenDocumentsReport extends BooksReport
{
    public static function period(): string
    {
        return AbstractReport::PERIOD_NONE;
    }

    public static function bases(): array
    {
        return [];
    }

    // -- What each side says

    /** OpenItems::RECEIVABLE or OpenItems::PAYABLE. */
    abstract protected static function side(): string;

    /** 'Client' or 'Vendor'. */
    abstract protected static function partyLabel(): string;

    /** 'Issued' or 'Bill date'. */
    abstract protected static function dateLabel(): string;

    /** 'Open invoices' or 'Unpaid bills': the count's label. */
    abstract protected static function countLabel(): string;

    /** Whether a document belongs on this list. */
    abstract protected function lists(OpenItem $item): bool;

    /**
     * @param  list<int> $ids
     * @return array<int, string>
     */
    abstract protected function partyNames(array $ids): array;

    abstract protected function documentUrl(OpenItem $item): string;

    /** The aging this list is read beside, by key, for the note that points at it. */
    abstract protected static function agingTitle(): string;

    // -- The dataset

    public function dataset(ReportRequest $request): ReportResult
    {
        $today = $request->to;
        $zero  = self::zero($request);
        $rest  = $zero;
        $open  = [];

        foreach ((new OpenItems())->asOf(static::side(), $today) as $item) {
            if ($item->namesDocument() && $this->lists($item) && !$item->balance->isZero() && !$item->balance->isNegative()) {
                $open[] = $item;
            } else {
                $rest = $rest->plus($item->balance);
            }
        }

        usort($open, static fn(OpenItem $a, OpenItem $b): int => [$a->dueDate ?? '9999', $a->documentDate ?? '9999', $a->reference] <=> [$b->dueDate ?? '9999', $b->documentDate ?? '9999', $b->reference]);

        // The figures are the whole list's, whatever the screen shows of it.
        $total   = $zero;
        $pastDue = $zero;
        foreach ($open as $item) {
            $total = $total->plus($item->balance);
            if ($item->daysPastDue($today) > 0) {
                $pastDue = $pastDue->plus($item->balance);
            }
        }

        $shown = $request->full ? $open : array_slice($open, 0, self::SCREEN_LINES);
        $names = $this->partyNames(array_values(array_unique(array_map(static fn(OpenItem $item): int => $item->partyId, $shown))));
        $rows  = [];

        foreach ($shown as $item) {
            $row = new ReportRow('detail', [
                'reference' => $item->reference !== '' ? $item->reference : ucfirst($item->docType) . ' ' . $item->docId,
                'party'     => $names[$item->partyId] ?? '',
                'date'      => $item->documentDate,
                'due'       => $item->dueDate,
                'balance'   => $item->balance->toDecimal(),
            ], $this->documentUrl($item));

            if ($item->daysPastDue($today) > 0) {
                $row->tones['due'] = ReportRow::TONE_BAD;
            }

            $rows[] = $row;
        }

        if ($rows !== []) {
            $rows[] = new ReportRow('total', ['reference' => 'Total', 'balance' => $total->toDecimal()]);
        }

        $notes = ['What is owed today, the oldest due first. ' . static::agingTitle() . ' reads the same balances by age and for any day.'];
        if (count($open) > count($shown)) {
            $notes[] = 'Showing the first ' . number_format_i18n(count($shown)) . ' of ' . number_format_i18n(count($open)) . ' ' . lcfirst(static::countLabel()) . '. The total is for all of them, and the download carries every one.';
        }
        if (!$rest->isZero()) {
            $notes[] = static::agingTitle() . ' also holds what is not a row here: entries that name no document, and money held beyond what a document asked.';
        }

        return new ReportResult(
            columns: [
                new ReportColumn('reference', 'Reference'),
                new ReportColumn('party', static::partyLabel()),
                new ReportColumn('date', static::dateLabel(), 'date'),
                new ReportColumn('due', 'Due', 'date'),
                new ReportColumn('balance', 'Balance', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['balance' => $total->toDecimal()],
            notes: $notes,
            figures: [
                ['label' => static::countLabel(), 'value' => (string) count($open), 'type' => 'count', 'tone' => 'grey'],
                ['label' => 'Total owed', 'value' => $total->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Past due', 'value' => $pastDue->toDecimal(), 'tone' => $pastDue->isZero() ? 'grey' : 'red'],
            ],
        );
    }
}
