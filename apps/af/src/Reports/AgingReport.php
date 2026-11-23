<?php
// src/Reports/AgingReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\OpenItem;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRanges;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * What is owed on a day, by how long it has been owed (REPORTS.md 4,
 * modules/reports.md 5): every document with a balance left on it,
 * under the client or vendor it belongs to, in five buckets counted
 * past the due date. A document with no due date is not yet due, and
 * so is money held beyond what a document asked, which shows below
 * zero. The foot of the table is the lines that name no document,
 * under a heading of their own, so the total is the account's
 * balance on that day whatever was posted by hand: each line a row
 * with its entry's number, date and words, opening the entry, the
 * first OpenItems::LOOSE_LINES of them on screen with the rest in
 * one row, and their subtotal. One figure there was a number nobody
 * could trace.
 *
 * The receivable and the payable aging are this one report read on
 * the two sides of OpenItems; each says what its rows are called and
 * where they open. Accrual only: an aging is the open receivable or
 * payable, which a cash view reads as nothing.
 *
 * On screen the report lists every document while there are no more
 * than SCREEN_LINES of them. Past that it draws a row a client or
 * vendor, the largest balance first, and at most SCREEN_LINES of
 * those with the others summed in one row, so six thousand open
 * invoices are a page a browser can hold and the totals are still
 * the account's. The download carries every document, and the work
 * list beside it (Open Invoices, Unpaid Bills) pages through them.
 */
abstract class AgingReport extends BooksReport
{
    /** The buckets in the order they are read: column key => label (NAVIGATION.md 5). */
    public const BUCKETS = [
        'not_due' => 'Not yet due',
        'd1_30'   => '1 to 30 days',
        'd31_60'  => '31 to 60 days',
        'd61_90'  => '61 to 90 days',
        'over_90' => 'Over 90 days',
    ];

    /** How many characters of a loose line's words the screen draws; the download carries them whole. */
    private const LOOSE_WORDS = 40;

    public static function capability(): string
    {
        return Access::CAP_CORE;
    }

    public static function period(): string
    {
        return self::PERIOD_AS_OF;
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    public static function aiRows(): int
    {
        return 200;
    }

    // -- What each side says

    /** OpenItems::RECEIVABLE or OpenItems::PAYABLE. */
    abstract protected static function side(): string;

    /** 'Client' or 'Vendor': the first column's heading. */
    abstract protected static function partyLabel(): string;

    /** 'Entries with no invoice' or 'Entries with no bill' (NAVIGATION.md 5); a cash statement's note names it. */
    abstract public static function looseLabel(): string;

    /** 'invoices' or 'bills': what the documents are called in a sentence. */
    abstract protected static function documentsLabel(): string;

    /** The title of the work list that draws the same documents a row each. */
    abstract protected static function listTitle(): string;

    /**
     * @param  list<int> $ids
     * @return array<int, string> the clients' or the vendors' names
     */
    abstract protected function partyNames(array $ids): array;

    /** Where a document's row opens; '' for none. */
    abstract protected function documentUrl(OpenItem $item): string;

    /** Where a client's or vendor's heading leads; '' for none. */
    abstract protected function partyUrl(int $partyId): string;

    /** Where a bucket's total leads; '' for none. */
    abstract protected function bucketUrl(string $bucket): string;

    /** What the notes say about those links when the report is read on another day; '' for nothing. */
    abstract protected function linkNote(): string;

    // -- The dataset

    public function dataset(ReportRequest $request): ReportResult
    {
        $asOf  = $request->to;
        $zero  = self::zero($request);
        $open  = new OpenItems();
        $items = $open->asOf(static::side(), $asOf);
        $stray = $open->looseLines(static::side(), $asOf, $request->full ? null : OpenItems::LOOSE_LINES);

        $byParty = [];
        $loose   = $zero;
        $held    = 0;
        foreach ($items as $item) {
            if (!$item->namesDocument()) {
                $loose = $loose->plus($item->balance);
                continue;
            }
            $byParty[$item->partyId][] = $item;
            $held++;
        }

        $sums   = [];
        $totals = array_fill_keys(array_keys(self::BUCKETS), $zero);
        foreach ($byParty as $partyId => $documents) {
            $sums[$partyId] = array_fill_keys(array_keys(self::BUCKETS), $zero);

            foreach ($documents as $item) {
                $bucket                  = self::bucketOf($item, $asOf);
                $sums[$partyId][$bucket] = $sums[$partyId][$bucket]->plus($item->balance);
                $totals[$bucket]         = $totals[$bucket]->plus($item->balance);
            }
        }

        // A screen holds SCREEN_LINES documents; past that it is a row a party.
        $grouped = !$request->full && $held > self::SCREEN_LINES;
        $rows    = $grouped
            ? $this->partyRows($sums, $zero)
            : $this->documentRows($byParty, $sums, $asOf);

        // No document, so no due date: the lines that name none count
        // with what is not yet due.
        $totals['not_due'] = $totals['not_due']->plus($loose);
        $rows              = array_merge($rows, $this->looseRows($stray, $loose, $zero, $request->full));

        $total   = $this->sumRow('total', 'Total', $totals, '');
        $pastDue = $zero;
        foreach ($totals as $bucket => $sum) {
            $link = $this->bucketUrl($bucket);
            if ($link !== '' && !$sum->isZero()) {
                $total->links[$bucket] = $link;
            }
            $pastDue = $bucket === 'not_due' ? $pastDue : $pastDue->plus($sum);
        }
        if ($rows !== []) {
            $rows[] = $total;
        }

        $owed  = self::sum($totals, $zero);
        $notes = ['Days are counted past the due date as of ' . ReportRanges::label($asOf, $asOf) . '. A document with no due date is not yet due.'];
        if ($grouped) {
            $notes[] = $this->groupedNote($held, count($sums));
        }
        if ($stray['count'] > 0 || !$loose->isZero()) {
            $note = static::looseLabel() . ' are lines posted to the account by hand or by a statement line, which belong to no document. Each opens its journal entry.';
            if ($stray['count'] > count($stray['lines'])) {
                $note .= ' The first ' . number_format_i18n(count($stray['lines'])) . ' are listed, and the download carries them all.';
            }
            $notes[] = $note;
        }
        if ($asOf !== ReportRanges::today() && $this->linkNote() !== '') {
            $notes[] = $this->linkNote();
        }

        // A bucket's bar opens what its total opens.
        $series = [];
        $opens  = [];
        foreach (self::BUCKETS as $bucket => $label) {
            $series[$label] = $totals[$bucket]->toDecimal();
            if (isset($total->links[$bucket])) {
                $opens[$label] = $total->links[$bucket];
            }
        }

        // A due date is a document's, so a row a party has no column for one.
        $columns = [new ReportColumn('name', static::partyLabel())];
        if (!$grouped) {
            $columns[] = new ReportColumn('due', 'Due', 'date');
        }
        foreach (self::BUCKETS as $bucket => $label) {
            $columns[] = new ReportColumn($bucket, $label, 'money', 'right');
        }
        $columns[] = new ReportColumn('total', 'Total', 'money', 'right');

        return new ReportResult(
            columns: $columns,
            rows: $rows,
            totals: ['total' => $owed->toDecimal()],
            chart: $owed->isZero() ? [] : ['Owed' => $series],
            notes: $notes,
            figures: [
                ['label' => 'Total owed', 'value' => $owed->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Past due', 'value' => $pastDue->toDecimal(), 'tone' => $pastDue->isZero() ? 'grey' : 'red'],
                ['label' => self::BUCKETS['over_90'], 'value' => $totals['over_90']->toDecimal(), 'tone' => $totals['over_90']->isZero() ? 'grey' : 'red'],
            ],
            chartOptions: ['horizontal' => true, 'palette' => 'ordinal', 'type' => 'money', 'links' => $opens],
        );
    }

    /**
     * Every document a row, under the party it belongs to, the
     * parties by name and each one's documents oldest due first.
     *
     * @param  array<int, list<OpenItem>>           $byParty
     * @param  array<int, array<string, Money>>     $sums
     * @return list<ReportRow>
     */
    private function documentRows(array $byParty, array $sums, string $asOf): array
    {
        $names = $this->partyNames(array_keys($byParty));
        uksort($byParty, static fn(int $a, int $b): int => strnatcasecmp($names[$a] ?? '', $names[$b] ?? ''));

        $rows = [];
        foreach ($byParty as $partyId => $documents) {
            usort($documents, static fn(OpenItem $a, OpenItem $b): int => [$a->dueDate ?? '9999', $a->reference] <=> [$b->dueDate ?? '9999', $b->reference]);

            $name   = $names[$partyId] ?? 'No ' . strtolower(static::partyLabel());
            $rows[] = new ReportRow('header', ['name' => $name]);

            foreach ($documents as $item) {
                $bucket = self::bucketOf($item, $asOf);
                $rows[] = new ReportRow('detail', [
                    'name'  => $item->reference !== '' ? $item->reference : ucfirst($item->docType) . ' ' . $item->docId,
                    'due'   => $item->dueDate,
                    $bucket => $item->balance->toDecimal(),
                    'total' => $item->balance->toDecimal(),
                ], $this->documentUrl($item), 1);
            }

            if (count($documents) > 1) {
                $rows[] = $this->sumRow('subtotal', 'Total, ' . $name, $sums[$partyId], $this->partyUrl($partyId));
            }
        }

        return $rows;
    }

    /**
     * The lines that name no document, under their heading: a row
     * each with the entry's number, date and words, which opens the
     * entry through the short-link router, then one row for the lines
     * the screen did not list, then the subtotal, which is what the
     * account holds outside every document on that day. Nothing while
     * there is no such line.
     *
     * @param  array{count: int, total: Money, lines: list<array{entry_id: int, reference: string, date: string, text: string, amount: Money}>} $stray
     * @return list<ReportRow>
     */
    private function looseRows(array $stray, Money $loose, Money $zero, bool $full): array
    {
        if ($stray['count'] === 0 && $loose->isZero()) {
            return [];
        }

        $rows   = [new ReportRow('header', ['name' => static::looseLabel()])];
        $listed = $zero;

        foreach ($stray['lines'] as $line) {
            $listed = $listed->plus($line['amount']);
            $rows[] = new ReportRow('detail', [
                'name'    => self::looseName($line, $full),
                'not_due' => $line['amount']->toDecimal(),
                'total'   => $line['amount']->toDecimal(),
            ], GoController::recordUrl('journal-entry', $line['entry_id']), 1);
        }

        $more = $stray['count'] - count($stray['lines']);
        if ($more > 0) {
            $rest   = $stray['total']->minus($listed);
            $rows[] = new ReportRow('detail', [
                'name'    => number_format_i18n($more) . ($more === 1 ? ' more entry' : ' more entries'),
                'not_due' => $rest->toDecimal(),
                'total'   => $rest->toDecimal(),
            ], '', 1);
        }

        // A reversed entry and its reversal are left out as a pair
        // that sums to nothing. Where one of the two names a document
        // and the other does not, the pair leaves a figure, and it is
        // shown so the subtotal stays the account's.
        $other = $loose->minus($stray['total']);
        if (!$other->isZero()) {
            $rows[] = new ReportRow('detail', [
                'name'    => 'Reversed entries, net',
                'not_due' => $other->toDecimal(),
                'total'   => $other->toDecimal(),
            ], '', 1);
        }

        $sums            = array_fill_keys(array_keys(self::BUCKETS), $zero);
        $sums['not_due'] = $loose;
        $rows[]          = $this->sumRow('subtotal', 'Total, ' . static::looseLabel(), $sums, '');

        return $rows;
    }

    /**
     * A loose line's first cell: the entry's number, its date and the
     * line's own words, cut on screen so the row stays a row.
     *
     * @param array{reference: string, date: string, text: string} $line
     */
    private static function looseName(array $line, bool $full): string
    {
        $text = $line['text'];
        if (!$full && mb_strlen($text) > self::LOOSE_WORDS) {
            $text = rtrim(mb_substr($text, 0, self::LOOSE_WORDS - 3)) . '...';
        }

        $name = $line['reference'] !== '' ? $line['reference'] . ', ' : '';

        return $name . FormatUtils::date($line['date']) . ($text !== '' ? ': ' . $text : '');
    }

    /**
     * A party a row, the largest balance first: what the screen draws
     * when the documents are too many to list. Past SCREEN_LINES
     * parties the others are one row, so the rows still add up to the
     * total under them. Only the parties drawn are named.
     *
     * @param  array<int, array<string, Money>> $sums
     * @return list<ReportRow>
     */
    private function partyRows(array $sums, Money $zero): array
    {
        $owed = [];
        foreach ($sums as $partyId => $buckets) {
            $owed[$partyId] = self::sum($buckets, $zero);
        }
        uksort($owed, static fn(int $a, int $b): int => $owed[$b]->compare($owed[$a]) ?: $a <=> $b);

        $shown = array_slice(array_keys($owed), 0, self::SCREEN_LINES);
        $names = $this->partyNames($shown);
        $rows  = [];

        foreach ($shown as $partyId) {
            $rows[] = $this->sumRow('detail', $names[$partyId] ?? 'No ' . strtolower(static::partyLabel()), $sums[$partyId], $this->partyUrl($partyId));
        }

        $others = array_slice(array_keys($owed), self::SCREEN_LINES);
        if ($others !== []) {
            $rest = array_fill_keys(array_keys(self::BUCKETS), $zero);
            foreach ($others as $partyId) {
                foreach ($sums[$partyId] as $bucket => $sum) {
                    $rest[$bucket] = $rest[$bucket]->plus($sum);
                }
            }
            $rows[] = $this->sumRow('detail', number_format_i18n(count($others)) . ' more ' . strtolower(static::partyLabel()) . 's', $rest, '');
        }

        return $rows;
    }

    /** What the notes say when the screen drew a row a party. */
    private function groupedNote(int $documents, int $parties): string
    {
        $party = strtolower(static::partyLabel());
        $note  = number_format_i18n($documents) . ' ' . static::documentsLabel() . ' are too many to list here, so each ' . $party . ' is one row, the largest balance first';

        if ($parties > self::SCREEN_LINES) {
            $note .= ', and the ' . number_format_i18n(self::SCREEN_LINES) . ' largest are shown';
        }

        return $note . '. The download carries them all, and ' . static::listTitle() . ' lists them, the oldest due first.';
    }

    /** The bucket a document sits in on a day. Money held beyond what it asked is not past due. */
    public static function bucketOf(OpenItem $item, string $asOf): string
    {
        $days = $item->balance->isNegative() ? 0 : $item->daysPastDue($asOf);

        return match (true) {
            $days <= 0  => 'not_due',
            $days <= 30 => 'd1_30',
            $days <= 60 => 'd31_60',
            $days <= 90 => 'd61_90',
            default     => 'over_90',
        };
    }

    /** @param array<string, Money> $sums a figure for each bucket */
    private function sumRow(string $kind, string $label, array $sums, string $url): ReportRow
    {
        $cells = ['name' => $label];
        $total = null;
        foreach ($sums as $bucket => $sum) {
            $cells[$bucket] = $sum->isZero() ? null : $sum->toDecimal();
            $total          = $total === null ? $sum : $total->plus($sum);
        }
        $cells['total'] = $total?->toDecimal();

        return new ReportRow($kind, $cells, $url);
    }

    /** @param array<string, Money> $sums */
    private static function sum(array $sums, Money $zero): Money
    {
        foreach ($sums as $sum) {
            $zero = $zero->plus($sum);
        }

        return $zero;
    }
}
