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
 *
 * links gives any other cell a link of its own (a month's figure
 * opens that month), and tones colours a cell: by polarity, which is
 * how a Change column says whether a rise helps, or muted, which sets
 * a cell back (a contractor under the year's threshold). ReportChange
 * writes links and polarity for a report that compares.
 */
final class ReportRow
{
    public const KINDS = ['detail', 'subtotal', 'total', 'header'];

    public const TONE_GOOD  = 'good';
    public const TONE_BAD   = 'bad';
    public const TONE_MUTED = 'muted';

    public const TONES = [self::TONE_GOOD, self::TONE_BAD, self::TONE_MUTED];

    /** @var array<string, string> column key => the link of that cell */
    public array $links = [];

    /** @var array<string, string> column key => one of TONES */
    public array $tones = [];

    /** @param array<string, string|int|float|null> $cells column key => value */
    public function __construct(
        public string $kind,
        public array $cells,
        public string $url = '',
        public int $depth = 0,
    ) {
    }
}
