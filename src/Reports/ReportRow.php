<?php
// src/Reports/ReportRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/**
 * One row of a report table. The kind decides how it is drawn: a
 * header spans the table, a detail sits at its depth with the first
 * cell a link when url is set, a subtotal is bold with a hairline, a
 * total bold with a double rule.
 */
final class ReportRow
{
    public const KINDS = ['detail', 'subtotal', 'total', 'header'];

    /** @param array<string, string|int|float|null> $cells column key => value */
    public function __construct(
        public string $kind,
        public array $cells,
        public string $url = '',
        public int $depth = 0,
    ) {
    }
}
