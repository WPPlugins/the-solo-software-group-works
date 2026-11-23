<?php
// src/Reports/ReportChange.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What a comparison adds to a report: beside a figure, the
 * comparison period's figure, Change and Change %. One helper, so
 * no report works out a difference by hand and every Change column
 * reads the same way (REPORTS.md, Comparison).
 *
 * Change is the figure less the comparison's, in Money, and Change
 * % is that over the size of the comparison's figure, to one
 * decimal, blank where there was nothing to compare with. The
 * polarity says which way is good: 1 for a figure whose rise helps
 * (income, profit), -1 for one whose rise costs (an expense), 0 for
 * neither, which leaves both cells uncoloured.
 */
final class ReportChange
{
    public const SUFFIX_COMPARE = '_compare';
    public const SUFFIX_CHANGE  = '_change';
    public const SUFFIX_PERCENT = '_change_pct';

    /**
     * The three columns for the figure in column $key.
     *
     * @return list<ReportColumn>
     */
    public static function columns(string $key, string $compareLabel): array
    {
        return [
            new ReportColumn($key . self::SUFFIX_COMPARE, $compareLabel, 'money', 'right'),
            new ReportColumn($key . self::SUFFIX_CHANGE, 'Change', 'money', 'right'),
            new ReportColumn($key . self::SUFFIX_PERCENT, 'Change %', 'percent', 'right'),
        ];
    }

    /**
     * Writes a row's three cells and the tones of the last two.
     *
     * @param string $current the row's figure, a decimal string
     * @param string $compare the comparison period's, a decimal string
     */
    public static function apply(
        ReportRow $row,
        string $key,
        string $current,
        string $compare,
        string $currency,
        int $polarity = 0
    ): void {
        $now    = Money::fromDecimal($current, $currency);
        $then   = Money::fromDecimal($compare, $currency);
        $change = $now->minus($then);

        $row->cells[$key . self::SUFFIX_COMPARE] = $then->toDecimal();
        $row->cells[$key . self::SUFFIX_CHANGE]  = $change->toDecimal();
        $row->cells[$key . self::SUFFIX_PERCENT] = self::percent($change, $then);

        if ($polarity === 0 || $change->isZero()) {
            return;
        }

        $good = $change->isNegative() ? $polarity < 0 : $polarity > 0;
        $tone = $good ? ReportRow::TONE_GOOD : ReportRow::TONE_BAD;

        $row->tones[$key . self::SUFFIX_CHANGE]  = $tone;
        $row->tones[$key . self::SUFFIX_PERCENT] = $tone;
    }

    /**
     * The change as a percentage of the comparison's size, one
     * decimal, half away from zero, in integers; '' when the
     * comparison is zero and there is no base to take it of.
     */
    public static function percent(Money $change, Money $base): string
    {
        $size = abs($base->minor());
        if ($size === 0) {
            return '';
        }

        $tenths = intdiv(abs($change->minor()) * 2000 + $size, 2 * $size);

        return ($change->isNegative() && $tenths > 0 ? '-' : '') . intdiv($tenths, 10) . '.' . ($tenths % 10);
    }
}
