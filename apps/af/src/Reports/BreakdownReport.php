<?php
// src/Reports/BreakdownReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * A breakdown (modules/reports.md 10): one figure split across
 * names, the largest first, with its share of the whole, the whole
 * being the rows that take a share (takesShare()). Sales by
 * Client, Sales by Item, Expenses by Vendor and Expenses by Category
 * are each this with a different split, so each says only what it
 * splits by, what a row is called and where a row leads.
 *
 * A breakdown reads on either basis through Sums, compares with an
 * earlier period, and totals to a line of the profit and loss for
 * the same window, which is what makes it a breakdown of that line
 * and not a second opinion. Its chart is either bars across the
 * names or, where the report asks for months, a stack a month.
 */
abstract class BreakdownReport extends BooksReport
{
    /** How many names the bars chart draws before the rest fold into Other. */
    private const CHART_NAMES = 10;

    /** How many months a stacked chart draws; a longer window keeps its table and drops the chart. */
    private const CHART_MONTHS = 24;

    public static function bases(): array
    {
        return self::bothBases();
    }

    public static function comparison(): bool
    {
        return true;
    }

    public static function aiRows(): int
    {
        return 50;
    }

    // -- What each breakdown says

    /** 'Client', 'Vendor': the first column's heading. */
    abstract protected static function nameLabel(): string;

    /** 'Sales', 'Spent': the figure's heading. */
    abstract protected static function amountLabel(): string;

    /** The account types the figure is read over. */
    abstract protected static function types(): array;

    /** True where the figure rises with credits (sales), false where it rises with debits (costs). */
    abstract protected static function creditSide(): bool;

    /** 'Clients', 'Categories': what the count of names is called. */
    protected static function namesLabel(): string
    {
        return static::nameLabel() . 's';
    }

    /**
     * The window's figure by name and month, on the side a reader
     * expects: key => month (Y-m) => Money. The key is whatever the
     * breakdown groups by, an id or a word of its own.
     *
     * @return array<int|string, array<string, Money>>
     */
    abstract protected function figures(Sums $sums, string $from, string $to, ReportRequest $request): array;

    /**
     * @param  list<int|string> $keys
     * @return array<int|string, string> each key's name
     */
    abstract protected function names(array $keys): array;

    /** Where a row leads; '' for nowhere. */
    protected function rowUrl(int|string $key, ReportRequest $request): string
    {
        return '';
    }

    /** What the breakdown adds to the notes under the basis line. */
    protected function notes(ReportRequest $request, array $keys): array
    {
        return [];
    }

    /**
     * False for a row that is set against the whole and is no part
     * of it: Sales by Item's Discounts and returns, which is below
     * zero by nature. Such a row takes no share and is left out of
     * what the shares are of. With it in, every item's share was of
     * the net, the shares ran past 100% between them and the row
     * itself read a share below zero.
     */
    protected function takesShare(int|string $key): bool
    {
        return true;
    }

    /** True where the chart is a stack a month; bars across the names otherwise. */
    protected static function byMonth(): bool
    {
        return static::chart() === 'stacked';
    }

    // -- The dataset

    public function dataset(ReportRequest $request): ReportResult
    {
        $sums      = $this->sums($request->basis);
        $zero      = self::zero($request);
        $comparing = $request->compareTo !== null;

        $now  = $this->figures($sums, $request->from, $request->to, $request);
        $then = $comparing ? $this->figures($sums, (string) $request->compareFrom, $request->compareTo, $request) : [];

        $amounts = array_map(static fn(array $months): Money => self::sumOf($months, $zero), $now);
        $before  = array_map(static fn(array $months): Money => self::sumOf($months, $zero), $then);
        $keys    = array_keys($amounts + $before);
        $names   = $this->names($keys);

        // The largest first; names settle a tie, so the order holds.
        usort($keys, static function (int|string $a, int|string $b) use ($amounts, $names, $zero): int {
            $byAmount = ($amounts[$b] ?? $zero)->minor() <=> ($amounts[$a] ?? $zero)->minor();

            return $byAmount !== 0 ? $byAmount : strnatcasecmp($names[$a] ?? '', $names[$b] ?? '');
        });

        $total       = self::sumOf($amounts, $zero);
        $totalBefore = self::sumOf($before, $zero);
        $polarity    = static::creditSide() ? 1 : -1;
        $rows        = [];

        // The shares are of the rows that take one, which is every
        // row but a reduction set against the rest.
        $whole = $zero;
        foreach ($keys as $key) {
            if ($this->takesShare($key)) {
                $whole = $whole->plus($amounts[$key] ?? $zero);
            }
        }

        foreach ($keys as $key) {
            $amount = $amounts[$key] ?? $zero;
            $shared = $this->takesShare($key) && !$whole->isZero() && !$whole->isNegative();
            $row    = new ReportRow('detail', [
                'name'   => $names[$key] ?? (string) $key,
                'amount' => $amount->toDecimal(),
                'share'  => $shared ? ReportChange::percent($amount, $whole) : null,
            ], $this->rowUrl($key, $request));

            $rows[] = self::compare($row, 'amount', $amount, $comparing ? ($before[$key] ?? $zero) : null, $polarity);
        }

        if ($rows !== []) {
            $rows[] = self::compare(new ReportRow('total', ['name' => 'Total', 'amount' => $total->toDecimal()]), 'amount', $total, $comparing ? $totalBefore : null, $polarity);
        }

        $columns = [
            new ReportColumn('name', static::nameLabel()),
            new ReportColumn('amount', static::amountLabel(), 'money', 'right'),
        ];
        if ($comparing) {
            $columns = array_merge($columns, ReportChange::columns('amount', $request->compareLabel()));
        }
        $columns[] = new ReportColumn('share', 'Share', 'percent', 'right');

        $top     = $keys[0] ?? null;
        $figures = [
            array_filter(['label' => 'Total', 'value' => $total->toDecimal(), 'compare' => $comparing ? $totalBefore->toDecimal() : null, 'tone' => 'gold'], static fn($value): bool => $value !== null),
            ['label' => static::namesLabel(), 'value' => (string) count(array_filter($amounts, static fn(Money $amount): bool => !$amount->isZero())), 'type' => 'count', 'tone' => 'grey'],
        ];
        if ($top !== null && isset($amounts[$top]) && !$amounts[$top]->isZero()) {
            $figures[] = ['label' => 'Largest: ' . ($names[$top] ?? (string) $top), 'value' => $amounts[$top]->toDecimal(), 'tone' => 'teal'];
        }

        return new ReportResult(
            columns: $columns,
            rows: $rows,
            totals: ['amount' => $total->toDecimal()],
            chart: static::byMonth() ? $this->stack($request, $keys, $names, $now) : $this->bars($keys, $names, $amounts, $zero),
            notes: array_merge([self::basisNote($request->basis)], $this->notes($request, $keys)),
            figures: $figures,
            chartOptions: static::byMonth()
                ? ['type' => 'money', 'palette' => 'categorical']
                : ['type' => 'money', 'palette' => 'sequential', 'horizontal' => true],
        );
    }

    // -- Charts

    /**
     * One bar a name, the largest first, the names past the tenth
     * folded into one bar called Other.
     *
     * @param list<int|string>         $keys
     * @param array<int|string, string> $names
     * @param array<int|string, Money>  $amounts
     * @return array<string, array<string, string>>
     */
    private function bars(array $keys, array $names, array $amounts, Money $zero): array
    {
        $series = [];
        $other  = $zero;

        foreach ($keys as $key) {
            $amount = $amounts[$key] ?? $zero;
            if ($amount->isZero()) {
                continue;
            }
            if (count($series) < self::CHART_NAMES) {
                $series[self::distinct($series, $names[$key] ?? (string) $key)] = $amount->toDecimal();
            } else {
                $other = $other->plus($amount);
            }
        }
        if (!$other->isZero()) {
            $series['Other'] = $other->toDecimal();
        }

        return $series === [] ? [] : [static::amountLabel() => $series];
    }

    /**
     * One stack a month, a series a name, the largest name first:
     * the chart keeps four and folds the rest into Other itself.
     *
     * @param list<int|string>                            $keys
     * @param array<int|string, string>                   $names
     * @param array<int|string, array<string, Money>>     $now
     * @return array<string, array<string, string>>
     */
    private function stack(ReportRequest $request, array $keys, array $names, array $now): array
    {
        $months = self::monthsOf($request->from, $request->to);
        if (count($months) < 2 || count($months) > self::CHART_MONTHS) {
            return [];
        }

        $series = [];
        foreach ($keys as $key) {
            if (!isset($now[$key])) {
                continue;
            }
            $values = [];
            foreach ($months as $month) {
                $values[FormatUtils::date($month . '-01', 'M Y')] = isset($now[$key][$month]) ? $now[$key][$month]->toDecimal() : '0.00';
            }
            $series[self::distinct($series, $names[$key] ?? (string) $key)] = $values;
        }

        return $series;
    }

    /** A chart's series are keyed by name, so a second of a name is told apart. */
    private static function distinct(array $series, string $name): string
    {
        $label = $name;
        for ($n = 2; isset($series[$label]); $n++) {
            $label = $name . ' (' . $n . ')';
        }

        return $label;
    }

    // -- Sums

    /**
     * A movement folded to key => month => Money on the reading
     * side, where $keyOf says which name a row counts under.
     *
     * @param  list<array<string, mixed>>               $movement rows of Sums::movement() split by month
     * @param  callable(array<string, mixed>): int|string $keyOf
     * @return array<int|string, array<string, Money>>
     */
    protected static function fold(array $movement, callable $keyOf): array
    {
        $out = [];
        foreach ($movement as $row) {
            $key    = $keyOf($row);
            $month  = (string) ($row['month'] ?? '');
            $figure = static::creditSide() ? $row['net']->negate() : $row['net'];

            $out[$key][$month] = isset($out[$key][$month]) ? $out[$key][$month]->plus($figure) : $figure;
        }

        return $out;
    }

    /** @param array<int|string, Money> $figures */
    private static function sumOf(array $figures, Money $zero): Money
    {
        foreach ($figures as $figure) {
            $zero = $zero->plus($figure);
        }

        return $zero;
    }
}
