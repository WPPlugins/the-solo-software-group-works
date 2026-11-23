<?php
// src/Reports/JournalReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;

/**
 * The entries of a window, oldest first, each a block of its lines
 * with what kind of entry it is, the document that posted it and the
 * entry it reverses or is reversed by (REPORTS.md 3.6,
 * modules/reports.md 10): the audit view, and the file the
 * accountant package carries. An entry opens its own page.
 *
 * On screen an entry's first line names it and the lines under it
 * leave those cells empty, so a block reads as one; a download
 * repeats them on every line, since a flat file is sorted and
 * filtered by them. The screen draws the first SCREEN_LINES entries
 * and says how many there are.
 */
final class JournalReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_journal';
    }

    public static function title(): string
    {
        return 'Journal';
    }

    public static function icon(): string
    {
        return 'log';
    }

    public static function description(): string
    {
        return 'Every entry in order, with its lines and what posted it.';
    }

    public static function group(): string
    {
        return self::GROUP_ACCOUNTING;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function filters(): array
    {
        return [
            'kind' => ['label' => 'Entry type', 'placeholder' => 'All types', 'options' => JournalEntry::KIND_LABELS],
        ];
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $names = [];
        foreach ($this->accounts() as $row) {
            $names[(int) $row['account']->id] = self::accountLabel($row['account']);
        }

        $kind    = (string) ($request->filters['kind'] ?? '');
        $read    = (new LedgerQuery())->entries($request->from, $request->to, $kind === '' ? [] : ['kind' => $kind], $request->full ? null : self::SCREEN_LINES);
        $zero    = self::zero($request);
        $debits  = $zero;
        $credits = $zero;
        $rows    = [];

        foreach ($read['entries'] as $entry) {
            $url    = admin_url('admin.php?page=tssg-journal-view&id=' . $entry['entry_id']);
            $source = $entry['source_reference'] !== ''
                ? Posting::sourceLabelFor($entry['source_type']) . ' ' . $entry['source_reference']
                : ($entry['source_type'] !== '' ? Posting::sourceLabelFor($entry['source_type']) : 'Typed by a person');
            $head   = [
                'entry'  => $entry['reference'],
                'date'   => $entry['date'],
                'kind'   => self::kindOf($entry),
                'source' => $source,
            ];

            foreach ($entry['lines'] as $index => $line) {
                $first = $index === 0;
                $cells = ($first || $request->full ? $head : ['entry' => '', 'date' => null, 'kind' => '', 'source' => '']) + [
                    'account'     => $names[$line['account_id']] ?? 'Account ' . $line['account_id'],
                    'description' => $line['description'] !== '' ? $line['description'] : $entry['memo'],
                    'debit'       => $line['debit']->isZero() ? null : $line['debit']->toDecimal(),
                    'credit'      => $line['credit']->isZero() ? null : $line['credit']->toDecimal(),
                ];

                $row = new ReportRow('detail', $cells, $first || $request->full ? $url : '');
                if ($first || $request->full) {
                    $document = Posting::documentUrl($entry['source_type'], $entry['source_id'], $entry['source_reference']);
                    if ($document !== '') {
                        $row->links['source'] = $document;
                    }
                }
                $rows[] = $row;

                $debits  = $debits->plus($line['debit']);
                $credits = $credits->plus($line['credit']);
            }
        }

        if ($rows !== []) {
            $rows[] = new ReportRow('total', ['entry' => 'Total', 'debit' => $debits->toDecimal(), 'credit' => $credits->toDecimal()]);
        }

        $notes = [];
        if ($read['count'] > count($read['entries'])) {
            $notes[] = 'Showing the first ' . number_format_i18n(count($read['entries'])) . ' of ' . number_format_i18n($read['count'])
                . ' entries. Download the CSV for every entry, or narrow the dates.';
        }

        return new ReportResult(
            columns: [
                new ReportColumn('entry', 'Entry'),
                new ReportColumn('date', 'Date', 'date'),
                new ReportColumn('kind', 'Type'),
                new ReportColumn('source', 'Source'),
                new ReportColumn('account', 'Account'),
                new ReportColumn('description', 'Description'),
                new ReportColumn('debit', 'Debit', 'money', 'right'),
                new ReportColumn('credit', 'Credit', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['debit' => $debits->toDecimal(), 'credit' => $credits->toDecimal()],
            notes: $notes,
            figures: [
                ['label' => 'Entries', 'value' => (string) $read['count'], 'type' => 'count'],
                ['label' => 'Debits', 'value' => $debits->toDecimal()],
                ['label' => 'Credits', 'value' => $credits->toDecimal()],
            ],
        );
    }

    /** 'Posting', 'Reversal of JE-000014', 'Posting, reversed by JE-000016', with the intended day where the lock date moved the entry. */
    private static function kindOf(array $entry): string
    {
        $label = JournalEntry::KIND_LABELS[$entry['kind']] ?? ucfirst((string) $entry['kind']);

        if ($entry['reverses_reference'] !== '') {
            $label .= ' of ' . $entry['reverses_reference'];
        }
        if ($entry['reversed_by_reference'] !== '') {
            $label .= ', reversed by ' . $entry['reversed_by_reference'];
        }
        if ($entry['original_date'] !== null && $entry['original_date'] !== $entry['date']) {
            $label .= ', dated ' . FormatUtils::date((string) $entry['original_date']);
        }

        return $label;
    }
}
