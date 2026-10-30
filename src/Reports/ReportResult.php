<?php
// src/Reports/ReportResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/**
 * What dataset() returns: columns, rows, totals, the chart series
 * the report built, and one-line footnotes. The row kinds are what
 * let the same rows render as an indented statement, a flat CSV and
 * a chart series without three code paths. Money crosses as decimal
 * strings, formatted at the edge by FormatUtils::currency().
 */
final class ReportResult
{
    /**
     * @param list<ReportColumn>    $columns
     * @param list<ReportRow>       $rows
     * @param array<string, string> $totals column key => decimal string
     * @param array<string, array>  $chart  series => [label => value]
     * @param list<string>          $notes  'Cash basis', 'Excludes drafts'
     */
    public function __construct(
        public array $columns = [],
        public array $rows = [],
        public array $totals = [],
        public array $chart = [],
        public array $notes = [],
    ) {
    }
}
