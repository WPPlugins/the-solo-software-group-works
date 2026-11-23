<?php
// src/Reports/ReportResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/**
 * What dataset() returns: columns, rows, totals, the chart series
 * the report built, one-line footnotes and the headline figures.
 * The row kinds are what let the same rows render as an indented
 * statement, a flat CSV and a chart series without three code
 * paths. Money crosses as decimal strings, formatted at the edge by
 * FormatUtils::currency().
 *
 * figures are the stat cards above the table and on a dashboard
 * widget. They are the report's to choose, because a statement's
 * headline figures are rows (Net Sales, Net Profit), not column
 * totals. Each is
 *
 *   label    'Net Profit'
 *   value    a decimal string, a number or text, by type
 *   type     a ReportColumn type; money when left out
 *   compare  the comparison period's value, where the report compares
 *   tone     gold, teal, red or grey, as StatStrip draws them
 *   url      what the card opens; the report itself when left out
 *
 * chartOptions say how the chart component draws the series:
 * horizontal (bool), palette (sequential, categorical, diverging,
 * emphasis) and type (money, count, percent).
 */
final class ReportResult
{
    /**
     * @param list<ReportColumn>          $columns
     * @param list<ReportRow>             $rows
     * @param array<string, string>       $totals       column key => decimal string
     * @param array<string, array>        $chart        series => [label => decimal string]
     * @param list<string>                $notes        'Cash basis', 'Excludes drafts'
     * @param list<array<string, string>> $figures
     * @param array<string, mixed>        $chartOptions
     */
    public function __construct(
        public array $columns = [],
        public array $rows = [],
        public array $totals = [],
        public array $chart = [],
        public array $notes = [],
        public array $figures = [],
        public array $chartOptions = [],
    ) {
    }

    /** How many rows of a kind the result holds; every row when no kind is given. */
    public function count(string $kind = ''): int
    {
        if ($kind === '') {
            return count($this->rows);
        }

        return count(array_filter($this->rows, static fn(ReportRow $row): bool => $row->kind === $kind));
    }
}
