<?php
// src/Reports/Form1099SummaryReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Tax\Form1099;
use TSSG\Works\Af\Tax\Form1099Row;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;

/**
 * The 1099 Summary (modules/reports.md 10): each contractor of a
 * calendar year with what was paid toward a 1099, what went by card
 * and so is the card company's to report, the year's threshold, and
 * whether a form is due. It is Form1099::forYear(), which the 1099s
 * tab reads, so the sheet and the tab cannot disagree.
 *
 * No cell holds a tax ID or any part of one: the row says only
 * whether one is on file. The file for filing, which does hold them,
 * stays the 1099s tab's and a Works Admin's. A contractor under the
 * threshold is listed set back, and a row opens the vendor.
 */
final class Form1099SummaryReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_1099_summary';
    }

    public static function title(): string
    {
        return '1099 Summary';
    }

    public static function icon(): string
    {
        return 'report-form';
    }

    public static function description(): string
    {
        return 'Each contractor of a year: what was paid, and whether a 1099 is due.';
    }

    public static function group(): string
    {
        return self::GROUP_TAXES;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function period(): string
    {
        return AbstractReport::PERIOD_YEAR;
    }

    /** A 1099 is a calendar year's, whatever month the books' own year starts in. */
    public static function fiscalYearStartMonth(): int
    {
        return 1;
    }

    /** A row is a contractor's year as one sum, and holds no tax ID, so the assistant may read them. */
    public static function aiRows(): int
    {
        return 100;
    }

    /** A vendor's 1099 flag, address and tax ID change without a journal entry. */
    public static function dataVersion(): string
    {
        return '';
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $year  = $request->year;
        $zero  = self::zero($request);
        $rows  = [];
        $paid  = $zero;
        $due   = 0;
        $short = 0;
        $limit = null;

        foreach ((new Form1099())->forYear($year) as $line) {
            $limit ??= $line->threshold;
            $paid    = $paid->plus($line->paid);
            $due    += $line->over ? 1 : 0;
            $short  += $line->over && $line->missing !== [] ? 1 : 0;

            $row = new ReportRow('detail', [
                'vendor'    => $line->vendor->displayTitle() . ($line->archived ? ' (archived)' : ''),
                'paid'      => $line->paid->toDecimal(),
                'by_card'   => $line->byCard->isZero() ? null : $line->byCard->toDecimal(),
                'threshold' => $line->threshold->toDecimal(),
                'status'    => $line->over ? 'File a 1099' : 'Under',
                'needs'     => self::needs($line),
            ], $line->vendor->adminEditUrl());

            if (!$line->over) {
                // Listed so the year is whole; nothing is asked of the reader.
                $row->tones = array_fill_keys(array_keys($row->cells), ReportRow::TONE_MUTED);
            } elseif ($line->missing !== []) {
                $row->tones['needs'] = ReportRow::TONE_BAD;
            }
            $rows[] = $row;
        }

        if ($rows !== []) {
            $rows[] = new ReportRow('total', ['vendor' => 'Total', 'paid' => $paid->toDecimal()]);
        }

        return new ReportResult(
            columns: [
                new ReportColumn('vendor', 'Vendor'),
                new ReportColumn('paid', 'Paid', 'money', 'right'),
                new ReportColumn('by_card', 'By card', 'money', 'right'),
                new ReportColumn('threshold', 'Threshold', 'money', 'right'),
                new ReportColumn('status', '1099'),
                new ReportColumn('needs', 'Still needed'),
            ],
            rows: $rows,
            totals: ['paid' => $paid->toDecimal()],
            notes: [
                'Calendar year ' . $year . '. Paid is what counts toward a 1099; a payment by card is the card company\'s to report and is not in it.',
                'This sheet holds no tax ID. The file for filing is on Taxes, 1099s, for a Works Admin.',
            ],
            figures: [
                ['label' => '1099s to file', 'value' => (string) $due, 'type' => 'count', 'tone' => $due > 0 ? 'gold' : 'grey'],
                ['label' => 'Missing information', 'value' => (string) $short, 'type' => 'count', 'tone' => $short > 0 ? 'red' : 'grey'],
                ['label' => 'Paid to contractors', 'value' => $paid->toDecimal(), 'tone' => 'teal'],
            ],
        );
    }

    /** 'Tax ID, address': what a form still needs from the vendor, in words; '' when nothing. */
    private static function needs(Form1099Row $line): string
    {
        $needs = [];
        if ($line->isMissing(Form1099Row::MISSING_TAX_ID)) {
            $needs[] = 'Tax ID';
        }
        if ($line->isMissing(Form1099Row::MISSING_ADDRESS)) {
            $needs[] = 'Address';
        }

        return implode(', ', $needs);
    }
}
