<?php
// src/Reports/ReportRequest.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * The parameters one dataset is built for. fromQuery() is the one
 * place a report's arguments are read, against the validated map
 * the report declares, the way FilterCollection::fromGlobals()
 * reads a list's: an argument not in the map, or a value outside a
 * filter's options, is dropped before it reaches a query. The
 * controller hands it the query array; a report never reads request
 * input itself.
 *
 * The dates follow the report's period(). A range report reads
 * range (a ReportRanges key, with from and to for custom) and opens
 * on This month; a report read on one date reads range, or as_of
 * with a typed date, opens on today and carries that date as both
 * from and to; a report read by year reads year and carries the
 * year's first and last day; a report with no date reads none and
 * carries today as to, so its cache entry turns over at midnight.
 */
final class ReportRequest
{
    /** @param array<string, string> $filters name => value */
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?string $compareFrom,
        public readonly ?string $compareTo,
        public readonly string $basis,
        public readonly array $filters,
        public readonly string $currency,
        public readonly string $range = '',
        public readonly int $year = 0,
        public readonly string $compare = '',
        public readonly bool $full = false,
        public readonly string $period = AbstractReport::PERIOD_RANGE,
    ) {
    }

    /**
     * @param array<string, mixed> $query range, from, to, as_of, year, compare ('previous' | 'last_year'), basis,
     *                                    the report's filters by name, and full, which only a download sets (true)
     */
    public static function fromQuery(AbstractReport $report, array $query): self
    {
        $period = $report::period();
        $fiscal = $report::fiscalYearStartMonth();
        $today  = ReportRanges::today();

        [$from, $to, $range, $year] = match ($period) {
            AbstractReport::PERIOD_NONE  => ['', $today, '', 0],
            AbstractReport::PERIOD_YEAR  => self::yearDates($query, $fiscal, $today),
            AbstractReport::PERIOD_AS_OF => self::asOfDates($query, $fiscal, $today),
            default                      => self::rangeDates($query, $fiscal, $today),
        };

        $compare = self::text($query, 'compare');
        if (!$report::comparison()
            || !in_array($compare, [ReportRanges::COMPARE_PREVIOUS, ReportRanges::COMPARE_LAST_YEAR], true)
        ) {
            $compare = '';
        }
        [$compareFrom, $compareTo] = ReportRanges::compare($compare, $period, $range, $from, $to);

        $bases = $report::bases();
        $basis = self::text($query, 'basis');
        if ($bases === []) {
            $basis = '';
        } elseif (!in_array($basis, $bases, true)) {
            $default = $report::defaultBasis();
            $basis   = in_array($default, $bases, true) ? $default : $bases[0];
        }

        return new self(
            $from,
            $to,
            $compareFrom,
            $compareTo,
            $basis,
            self::filterValues($report, $query),
            Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD'),
            $range,
            $year,
            $compare,
            ($query['full'] ?? false) === true,
            $period
        );
    }

    /** Stable for the same parameters; the cache key with the report's dataVersion() beside it. */
    public function cacheKey(): string
    {
        return md5(serialize(get_object_vars($this)));
    }

    /**
     * The same view as query arguments, for a link: a headline
     * figure's, a widget's, the printed sheet's and the download's.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        $query = [];

        if ($this->year > 0) {
            $query['year'] = (string) $this->year;
        } elseif ($this->range !== '') {
            $query['range'] = $this->range;
            if ($this->range === ReportRanges::CUSTOM) {
                $query += $this->period === AbstractReport::PERIOD_AS_OF
                    ? ['as_of' => $this->to]
                    : ['from' => $this->from, 'to' => $this->to];
            }
        }

        if ($this->basis !== '') {
            $query['basis'] = $this->basis;
        }
        if ($this->compare !== '') {
            $query['compare'] = $this->compare;
        }

        return $query + $this->filters;
    }

    /** The period in words: "November 2026", "Oct 31, 2026", "2026". */
    public function periodLabel(): string
    {
        return ReportRanges::label($this->from, $this->to);
    }

    /** The comparison period in words, or '' when nothing is compared. */
    public function compareLabel(): string
    {
        return $this->compareTo === null ? '' : ReportRanges::label((string) $this->compareFrom, $this->compareTo);
    }

    // -- Reading the dates

    /** @return array{0: string, 1: string, 2: string, 3: int} from, to, range, year */
    private static function rangeDates(array $query, int $fiscal, string $today): array
    {
        $range = sanitize_key(self::text($query, 'range'));
        $from  = ReportRanges::date($query['from'] ?? null);
        $to    = ReportRanges::date($query['to'] ?? null);

        // Two typed dates with no preset named are a custom range, so
        // a link that carries dates alone opens on them.
        if (($range === '' || $range === ReportRanges::CUSTOM) && $from !== null && $to !== null) {
            return $from > $to ? [$to, $from, ReportRanges::CUSTOM, 0] : [$from, $to, ReportRanges::CUSTOM, 0];
        }

        // Custom with no dates yet is the default's dates under the
        // Custom fields, where a person without script types their own.
        $custom = $range === ReportRanges::CUSTOM;
        $dates  = $custom ? null : ReportRanges::resolve($range, $fiscal, $today);
        if ($dates === null || !isset(ReportRanges::options(AbstractReport::PERIOD_RANGE, $fiscal)[$range])) {
            $range = $custom ? ReportRanges::CUSTOM : ReportRanges::DEFAULT_RANGE;
            $dates = ReportRanges::resolve(ReportRanges::DEFAULT_RANGE, $fiscal, $today);
        }

        return [$dates[0], $dates[1], $range, 0];
    }

    /** @return array{0: string, 1: string, 2: string, 3: int} */
    private static function asOfDates(array $query, int $fiscal, string $today): array
    {
        $range = sanitize_key(self::text($query, 'range'));
        $date  = ReportRanges::date($query['as_of'] ?? null);

        if (($range === '' || $range === ReportRanges::CUSTOM) && $date !== null) {
            return [$date, $date, ReportRanges::CUSTOM, 0];
        }

        $custom = $range === ReportRanges::CUSTOM;
        $dates  = $custom ? null : ReportRanges::resolve($range, $fiscal, $today);
        if ($dates === null || !isset(ReportRanges::options(AbstractReport::PERIOD_AS_OF, $fiscal)[$range])) {
            $range = $custom ? ReportRanges::CUSTOM : ReportRanges::DEFAULT_AS_OF;
            $dates = [$today, $today];
        }

        return [$dates[0], $dates[1], $range, 0];
    }

    /**
     * A year from 2000 through the fiscal year today falls in, else
     * that one: a link may carry a year older than the select offers.
     *
     * @return array{0: string, 1: string, 2: string, 3: int}
     */
    private static function yearDates(array $query, int $fiscal, string $today): array
    {
        $current = ReportRanges::fiscalYearOf($today, $fiscal);
        $year    = is_scalar($query['year'] ?? null) ? (int) $query['year'] : 0;
        if ($year < 2000 || $year > $current) {
            $year = $current;
        }

        [$from, $to] = ReportRanges::yearBounds($year, $fiscal);

        return [$from, $to, '', $year];
    }

    /** One argument as text; '' for one that is missing or is not a single value. */
    private static function text(array $query, string $name): string
    {
        return is_scalar($query[$name] ?? null) ? (string) $query[$name] : '';
    }

    /** @return array<string, string> the report's filters that the query names with a value its options hold */
    private static function filterValues(AbstractReport $report, array $query): array
    {
        $filters = [];
        foreach ($report::filters() as $name => $filter) {
            if (!isset($query[$name]) || !is_scalar($query[$name]) || (string) $query[$name] === '') {
                continue;
            }
            $value   = (string) $query[$name];
            $options = $filter['options'] ?? null;
            if (is_callable($options)) {
                $options = $options();
            }
            // A list of choices holds the value or drops it, an empty one
            // included: with nothing to choose, no value is one of them.
            // It kept anything while the list was empty until pass 5 of
            // the security review read REPORTS.md's sentence against it.
            if (is_array($options) && !self::holds($options, $value)) {
                continue;
            }
            $filters[$name] = $value;
        }

        return $filters;
    }

    /** Whether a filter's options hold a value, under a heading or not (COMPONENTS.md, options under headings). */
    private static function holds(array $options, string $value): bool
    {
        foreach ($options as $key => $option) {
            if (is_array($option) ? array_key_exists($value, $option) : (string) $key === $value) {
                return true;
            }
        }

        return false;
    }
}
