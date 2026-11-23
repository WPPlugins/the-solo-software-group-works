<?php
// src/Reports/ReportRanges.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use TSSG\Works\Utils\FormatUtils;

/**
 * The periods a report is read over: the presets its toolbar
 * offers, the dates each resolves to, and the period a comparison
 * reads beside it (REPORTS.md, Parameters).
 *
 * Every period is counted from the month the fiscal year starts in,
 * which the report names (AbstractReport::fiscalYearStartMonth()):
 * a quarter is a quarter of the fiscal year, and a fiscal year is
 * named for the calendar year it ends in, as Books names its own.
 * HasDateFilter's last_year is a rolling year and is not offered,
 * so "Last year" on a report always means the fiscal year before
 * this one. The clock is current_datetime(), the site's, as that
 * trait's is.
 */
final class ReportRanges
{
    public const CUSTOM = 'custom';

    public const DEFAULT_RANGE = 'this_month';
    public const DEFAULT_AS_OF = 'today';

    public const COMPARE_PREVIOUS  = 'previous';
    public const COMPARE_LAST_YEAR = 'last_year';

    /** How many years a report read by year offers, this one first. */
    private const YEARS_OFFERED = 7;

    private const DATE = 'Y-m-d';

    // -- The presets

    /**
     * The toolbar's choices for a period kind, key => label; a year
     * report's are its years.
     *
     * @return array<string, string>
     */
    public static function options(string $period, int $fiscalStart): array
    {
        $year = self::month($fiscalStart) === 1 ? 'year' : 'fiscal year';

        if ($period === AbstractReport::PERIOD_RANGE) {
            return [
                'this_month'       => 'This month',
                'last_month'       => 'Last month',
                'this_quarter'     => 'This quarter',
                'last_quarter'     => 'Last quarter',
                'this_fiscal_year' => 'This ' . $year,
                'last_fiscal_year' => 'Last ' . $year,
                'year_to_date'     => 'Year to date',
                'last_30d'         => 'Last 30 days',
                'last_90d'         => 'Last 90 days',
                self::CUSTOM       => 'Custom',
            ];
        }

        if ($period === AbstractReport::PERIOD_AS_OF) {
            return [
                'today'                => 'Today',
                'end_last_month'       => 'End of last month',
                'end_last_quarter'     => 'End of last quarter',
                'end_last_fiscal_year' => 'End of last ' . $year,
                self::CUSTOM           => 'Custom',
            ];
        }

        if ($period === AbstractReport::PERIOD_YEAR) {
            $options = [];
            foreach (self::years($fiscalStart) as $y) {
                $options[(string) $y] = self::month($fiscalStart) === 1 ? (string) $y : 'Fiscal year ' . $y;
            }

            return $options;
        }

        return [];
    }

    /**
     * The dates a preset means today, or null for custom and for a
     * key that is not one. A preset of a report read on one date
     * answers that date twice.
     *
     * @return ?array{0: string, 1: string} [from, to]
     */
    public static function resolve(string $key, int $fiscalStart, ?string $today = null): ?array
    {
        $now   = new DateTimeImmutable($today ?? self::today());
        $start = self::month($fiscalStart);
        $day   = $now->format(self::DATE);

        $month       = $now->modify('first day of this month');
        $quarter     = self::quarterStart($now, $start);
        [$fyFrom, $fyTo] = self::yearBounds(self::fiscalYearOf($day, $start), $start);
        $lastYear    = self::yearBounds(self::fiscalYearOf($day, $start) - 1, $start);
        $ymd         = static fn(DateTimeImmutable $d): string => $d->format(self::DATE);

        return match ($key) {
            'this_month'       => [$ymd($month), $ymd($month->modify('last day of this month'))],
            'last_month'       => [$ymd($month->modify('-1 month')), $ymd($month->modify('-1 day'))],
            'this_quarter'     => [$ymd($quarter), $ymd($quarter->modify('+3 months -1 day'))],
            'last_quarter'     => [$ymd($quarter->modify('-3 months')), $ymd($quarter->modify('-1 day'))],
            'this_fiscal_year' => [$fyFrom, $fyTo],
            'last_fiscal_year' => $lastYear,
            'year_to_date'     => [$fyFrom, $day],
            'last_30d'         => [$ymd($now->modify('-29 days')), $day],
            'last_90d'         => [$ymd($now->modify('-89 days')), $day],

            'today'                => [$day, $day],
            'end_last_month'       => array_fill(0, 2, $ymd($month->modify('-1 day'))),
            'end_last_quarter'     => array_fill(0, 2, $ymd($quarter->modify('-1 day'))),
            'end_last_fiscal_year' => array_fill(0, 2, $lastYear[1]),

            default => null,
        };
    }

    // -- Comparison

    /**
     * The period a comparison reads beside the one shown.
     *
     * Previous period is the period just before, of the same length:
     * a range of whole months compares with the same number of whole
     * months before it, so This month reads against last month whole;
     * Year to date compares with the same days a year earlier; any
     * other range with the same number of days before it. A report
     * read on one date compares with the end of the period before:
     * the month before for today and a typed date, and the quarter or
     * the year before for those two ends. Same period last year is
     * the same dates, or the same month end, a year earlier.
     *
     * @return array{0: ?string, 1: ?string} [from, to]; nulls when nothing is compared
     */
    public static function compare(string $compare, string $period, string $range, string $from, string $to): array
    {
        if (!in_array($compare, [self::COMPARE_PREVIOUS, self::COMPARE_LAST_YEAR], true)
            || $period === AbstractReport::PERIOD_NONE
            || $to === ''
        ) {
            return [null, null];
        }

        if ($period === AbstractReport::PERIOD_AS_OF) {
            $months = $compare === self::COMPARE_LAST_YEAR ? 12 : match ($range) {
                'end_last_quarter'     => 3,
                'end_last_fiscal_year' => 12,
                default                => 1,
            };
            $date = self::shiftMonths($to, -$months);

            return [$date, $date];
        }

        if ($compare === self::COMPARE_LAST_YEAR || $range === 'year_to_date') {
            return [self::shiftMonths($from, -12), self::shiftMonths($to, -12)];
        }

        $start = new DateTimeImmutable($from);
        $end   = new DateTimeImmutable($to);

        if (self::isWholeMonths($from, $to)) {
            $months = ((int) $end->format('Y') - (int) $start->format('Y')) * 12
                + (int) $end->format('n') - (int) $start->format('n') + 1;

            return [
                $start->modify("-{$months} months")->format(self::DATE),
                $start->modify('-1 day')->format(self::DATE),
            ];
        }

        $days = $start->diff($end)->days + 1;

        return [
            $start->modify("-{$days} days")->format(self::DATE),
            $end->modify("-{$days} days")->format(self::DATE),
        ];
    }

    // -- Years

    /**
     * The years a report read by year offers: the fiscal year today
     * falls in, then the six before it.
     *
     * @return list<int>
     */
    public static function years(int $fiscalStart, ?string $today = null): array
    {
        $current = self::fiscalYearOf($today ?? self::today(), $fiscalStart);

        return range($current, $current - self::YEARS_OFFERED + 1);
    }

    /** The fiscal year a day falls in, named for the calendar year it ends in. */
    public static function fiscalYearOf(string $date, int $fiscalStart): int
    {
        $start = self::month($fiscalStart);
        $year  = (int) substr($date, 0, 4);

        return $start === 1 || (int) substr($date, 5, 2) < $start ? $year : $year + 1;
    }

    /** @return array{0: string, 1: string} a fiscal year's first and last day */
    public static function yearBounds(int $year, int $fiscalStart): array
    {
        $start = self::month($fiscalStart);
        if ($start === 1) {
            return [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)];
        }

        $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year - 1, $start));

        return [$first->format(self::DATE), $first->modify('+1 year -1 day')->format(self::DATE)];
    }

    // -- Words

    /**
     * A period in words, for the printed sheet, a column heading and
     * a file name's reader: "November 2026" for a whole month, "2026"
     * for a calendar year, one date for a day, else both ends.
     */
    public static function label(string $from, string $to): string
    {
        if ($to === '') {
            return '';
        }
        if ($from === '' || $from === $to) {
            return FormatUtils::date($to);
        }

        if (self::isWholeMonths($from, $to)) {
            if (substr($from, 0, 7) === substr($to, 0, 7)) {
                return FormatUtils::date($from, 'F Y');
            }
            if (substr($from, 5) === '01-01' && substr($to, 5) === '12-31' && substr($from, 0, 4) === substr($to, 0, 4)) {
                return substr($from, 0, 4);
            }
        }

        return substr($from, 0, 4) === substr($to, 0, 4)
            ? FormatUtils::date($from, 'M j') . ' to ' . FormatUtils::date($to)
            : FormatUtils::date($from) . ' to ' . FormatUtils::date($to);
    }

    /** Today on the site's clock. */
    public static function today(): string
    {
        return current_datetime()->format(self::DATE);
    }

    /** A real Y-m-d date, or null. */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!' . self::DATE, $value);

        return $parsed !== false && $parsed->format(self::DATE) === $value ? $value : null;
    }

    // -- Arithmetic

    private static function month(int $fiscalStart): int
    {
        return $fiscalStart >= 1 && $fiscalStart <= 12 ? $fiscalStart : 1;
    }

    /** The first day of the fiscal quarter a day falls in. */
    private static function quarterStart(DateTimeImmutable $day, int $start): DateTimeImmutable
    {
        $into = (((int) $day->format('n') - $start + 12) % 12) % 3;

        return $day->modify('first day of this month')->modify("-{$into} months");
    }

    private static function isWholeMonths(string $from, string $to): bool
    {
        return substr($from, 8) === '01'
            && $to === (new DateTimeImmutable($to))->modify('last day of this month')->format(self::DATE);
    }

    /**
     * A date moved by whole months. A month end stays a month end
     * (31 October back one is 30 September, 28 February 2027 back
     * twelve is 29 February 2026), and any other day keeps its number
     * where the month has it.
     */
    private static function shiftMonths(string $date, int $months): string
    {
        $day      = new DateTimeImmutable($date);
        $monthEnd = $date === $day->modify('last day of this month')->format(self::DATE);
        $target   = $day->modify('first day of this month')->modify(sprintf('%+d months', $months));
        $last     = (int) $target->format('t');

        return $target->format('Y-m-') . sprintf('%02d', $monthEnd ? $last : min((int) $day->format('j'), $last));
    }
}
