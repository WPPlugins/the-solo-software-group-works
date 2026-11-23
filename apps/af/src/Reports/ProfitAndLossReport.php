<?php
// src/Reports/ProfitAndLossReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * Income, cost of sales and expenses over a window, and what is left
 * (REPORTS.md 3.1, modules/reports.md 10). Every account with a
 * movement, in the chart's order: income with its contra accounts
 * last, each shown with its own sign so the section adds to Net
 * Sales; cost of sales, to Gross Profit; expenses under their
 * parents, to Total Expenses; and Net Profit. Sales tax is never
 * here on either basis, since it is a liability.
 *
 * It reads Sums::movement() once a month for the window and adds the
 * months up, so the total, the monthly columns and the chart cannot
 * disagree. On a cash basis the movement of Customer Deposits and
 * Customer Credits is one income line, which is what lets this
 * statement and the balance sheet agree to the cent. It compares
 * with an earlier period, narrows to one job, and shows a column a
 * month in place of the comparison. A figure opens the General
 * Ledger for its account and window, a month's figure for that month.
 */
final class ProfitAndLossReport extends BooksReport
{
    /** How many monthly columns a window may draw; a longer one shows its total. */
    private const MAX_MONTHS = 24;

    public static function key(): string
    {
        return 'af_profit_loss';
    }

    public static function title(): string
    {
        return 'Profit and Loss';
    }

    public static function icon(): string
    {
        return 'report-trend';
    }

    public static function description(): string
    {
        return 'What came in, what it cost, and what is left over a period.';
    }

    public static function group(): string
    {
        return self::GROUP_STATEMENTS;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function bases(): array
    {
        return self::bothBases();
    }

    public static function comparison(): bool
    {
        return true;
    }

    public static function chart(): ?string
    {
        return 'lines';
    }

    public static function aiRows(): int
    {
        return 200;
    }

    public static function filters(): array
    {
        return [
            'job'     => ['label' => 'Job', 'placeholder' => 'All jobs', 'options' => [self::class, 'jobOptions']],
            'columns' => ['label' => 'Columns', 'placeholder' => 'Total', 'options' => ['month' => 'By month']],
        ];
    }

    /** @return array<string, string> the jobs the journal's lines name */
    public static function jobOptions(): array
    {
        static $used = null;

        $names = ReportNames::jobs(($used ??= (new LedgerQuery())->dimensionsUsed())['jobs']);
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_combine(array_map('strval', array_keys($names)), array_values($names));
    }

    // -- The dataset

    public function dataset(ReportRequest $request): ReportResult
    {
        $sums      = $this->sums($request->basis);
        $job       = (int) ($request->filters['job'] ?? 0);
        $where     = ['types' => Account::PROFIT_AND_LOSS_TYPES] + ($job > 0 ? ['job' => $job] : []);
        $months    = self::monthsOf($request->from, $request->to);
        $byMonth   = ($request->filters['columns'] ?? '') === 'month' && count($months) <= self::MAX_MONTHS;
        $comparing = $request->compareTo !== null && !$byMonth;
        $zero      = self::zero($request);

        $now  = $this->read($sums, $request->from, $request->to, $where);
        $then = $request->compareTo !== null ? $this->read($sums, (string) $request->compareFrom, $request->compareTo, $where) : [];

        $columns = [new ReportColumn('account', 'Account')];
        if ($byMonth) {
            foreach ($months as $month) {
                $columns[] = new ReportColumn(self::monthKey($month), FormatUtils::date($month . '-01', 'M Y'), 'money', 'right');
            }
        }
        $columns[] = new ReportColumn('amount', $byMonth ? 'Total' : 'Amount', 'money', 'right');
        if ($comparing) {
            $columns = array_merge($columns, ReportChange::columns('amount', $request->compareLabel()));
        }

        // One section at a time: its accounts, then the line it adds to.
        $rows     = [];
        $sections = [];
        $plan     = [
            'income'  => ['Income', [Account::TYPE_INCOME], -1, 1],
            'cost'    => ['Cost of Sales', [Account::TYPE_COST_OF_SALES], 1, -1],
            'expense' => ['Expenses', [Account::TYPE_EXPENSE], 1, -1],
        ];

        foreach ($plan as $name => [$heading, $types, $sign, $polarity]) {
            $lines = [];
            foreach ($this->listed($types, static fn(int $id): bool => isset($now[$id]) || isset($then[$id])) as $row) {
                $lines[] = [(int) $row['account']->id, self::accountLabel($row['account']), $row['depth'], $row['account']->isContra()];
            }
            if ($name === 'income') {
                // The cash view's line sits with the income accounts, and
                // the contra accounts come last.
                $lines[] = [Sums::UNAPPLIED, self::UNAPPLIED_LABEL, 0, false];
                usort($lines, static fn(array $a, array $b): int => $a[3] <=> $b[3]);
            }

            $section = ['total' => array_fill_keys($months, $zero), 'compare' => $zero, 'rows' => []];
            foreach ($lines as [$accountId, $label, $depth]) {
                $figures = $now[$accountId] ?? [];
                $earlier = $then[$accountId] ?? [];
                if ($accountId === Sums::UNAPPLIED && $figures === [] && $earlier === []) {
                    continue;
                }

                $cells  = ['account' => $label];
                $amount = $zero;
                $links  = [];
                foreach ($months as $month) {
                    $figure                   = self::onSide($figures[$month] ?? $zero, $sign);
                    $amount                   = $amount->plus($figure);
                    $section['total'][$month] = $section['total'][$month]->plus($figure);
                    if ($byMonth) {
                        $cells[self::monthKey($month)] = $figure->isZero() ? null : $figure->toDecimal();
                        $links[self::monthKey($month)] = $this->ledgerUrl($accountId, max($request->from, $month . '-01'), min($request->to, self::monthEnd($month)));
                    }
                }
                $before             = self::onSide(self::total($earlier, $zero), $sign);
                $section['compare'] = $section['compare']->plus($before);

                $cells['amount'] = $amount->toDecimal();
                $row             = new ReportRow('detail', $cells, $this->ledgerUrl($accountId, $request->from, $request->to), 1 + $depth);
                $row->links      = array_filter($links);
                $section['rows'][] = self::compare($row, 'amount', $amount, $comparing ? $before : null, $polarity);
            }

            $sections[$name] = $section;
            $rows[]          = new ReportRow('header', ['account' => $heading]);
            $rows            = array_merge($rows, $section['rows']);

            [$label, $figures, $before, $subPolarity] = match ($name) {
                'income'  => ['Net Sales', $section['total'], $section['compare'], 1],
                'cost'    => ['Gross Profit', self::less($sections['income']['total'], $section['total']), $sections['income']['compare']->minus($section['compare']), 1],
                default   => ['Total Expenses', $section['total'], $section['compare'], -1],
            };
            $rows[] = $this->sumRow('subtotal', $label, $figures, $before, $byMonth, $comparing, $subPolarity, $zero);
        }

        $netByMonth = self::less(self::less($sections['income']['total'], $sections['cost']['total']), $sections['expense']['total']);
        $netBefore  = $sections['income']['compare']->minus($sections['cost']['compare'])->minus($sections['expense']['compare']);
        $rows[]     = $this->sumRow('total', 'Net Profit', $netByMonth, $netBefore, $byMonth, $comparing, 1, $zero);

        $netSales = self::total($sections['income']['total'], $zero);
        $costs    = self::total($sections['cost']['total'], $zero)->plus(self::total($sections['expense']['total'], $zero));
        $net      = self::total($netByMonth, $zero);
        $showThen = $request->compareTo !== null;

        return new ReportResult(
            columns: $columns,
            rows: $rows,
            totals: ['amount' => $net->toDecimal()],
            chart: $this->series($request, $months, $netByMonth, $then, $zero),
            notes: $this->notes($request, $sums, $now, $job, $byMonth),
            figures: [
                array_filter(['label' => 'Net Sales', 'value' => $netSales->toDecimal(), 'compare' => $showThen ? $sections['income']['compare']->toDecimal() : null, 'tone' => 'gold'], static fn($v): bool => $v !== null),
                array_filter(['label' => 'Costs', 'value' => $costs->toDecimal(), 'compare' => $showThen ? $sections['cost']['compare']->plus($sections['expense']['compare'])->toDecimal() : null, 'tone' => 'grey'], static fn($v): bool => $v !== null),
                array_filter(['label' => 'Net Profit', 'value' => $net->toDecimal(), 'compare' => $showThen ? $netBefore->toDecimal() : null, 'tone' => $net->isNegative() ? 'red' : 'teal'], static fn($v): bool => $v !== null),
            ],
            chartOptions: ['type' => 'money'],
        );
    }

    /**
     * A window's movement on the profit and loss accounts, by account
     * and month, as Money with debits above zero.
     *
     * @param  array<string, mixed> $where
     * @return array<int, array<string, Money>>
     */
    private function read(Sums $sums, string $from, string $to, array $where): array
    {
        $out = [];
        foreach ($sums->movement($from, $to, ['month'], $where) as $row) {
            $out[(int) $row['account_id']][(string) $row['month']] = $row['net'];
        }

        return $out;
    }

    /**
     * @param array<string, Money> $figures a section's figure a month
     */
    private function sumRow(string $kind, string $label, array $figures, Money $before, bool $byMonth, bool $comparing, int $polarity, Money $zero): ReportRow
    {
        $cells = ['account' => $label];
        if ($byMonth) {
            foreach ($figures as $month => $figure) {
                $cells[self::monthKey((string) $month)] = $figure->toDecimal();
            }
        }
        $amount          = self::total($figures, $zero);
        $cells['amount'] = $amount->toDecimal();

        return self::compare(new ReportRow($kind, $cells), 'amount', $amount, $comparing ? $before : null, $polarity);
    }

    /**
     * Net Profit a month as the chart's line, with the earlier
     * period's beside it where the report compares, month against
     * month in order. A window of one month has no line to draw.
     *
     * @param  list<string>                     $months
     * @param  array<string, Money>             $net
     * @param  array<int, array<string, Money>> $then
     * @return array<string, array<string, string>>
     */
    private function series(ReportRequest $request, array $months, array $net, array $then, Money $zero): array
    {
        if (count($months) < 2) {
            return [];
        }

        $labels = array_map(static fn(string $month): string => FormatUtils::date($month . '-01', 'M Y'), $months);
        $series = ['Net Profit' => array_combine($labels, array_map(static fn(string $month): string => $net[$month]->toDecimal(), $months))];

        if ($request->compareTo !== null) {
            $earlier = self::monthsOf((string) $request->compareFrom, $request->compareTo);
            $values  = [];
            foreach ($labels as $index => $label) {
                $month  = $earlier[$index] ?? null;
                $figure = $zero;
                foreach ($then as $accountId => $figures) {
                    if ($month !== null && isset($figures[$month])) {
                        // Income is a credit, so profit is the movement turned over.
                        $figure = $figure->minus($figures[$month]);
                    }
                }
                $values[$label] = $figure->toDecimal();
            }
            $series[$request->compareLabel()] = $values;
        }

        return $series;
    }

    /**
     * @param  array<int, array<string, Money>> $now
     * @return list<string>
     */
    private function notes(ReportRequest $request, Sums $sums, array $now, int $job, bool $byMonth): array
    {
        $notes = [self::basisNote($request->basis)];

        if (isset($now[Sums::UNAPPLIED])) {
            $note = self::UNAPPLIED_LABEL . ' is money received as a deposit, or held as a credit, that no invoice has used yet. '
                . 'It counts the day it arrives and moves to the lines of the sale the day it is applied.';

            // The line falls as money is applied, so a period that
            // applied more than it took in reads below zero. The sums
            // are debits less credits, and income reads on the other
            // side.
            $held = self::zero($request);
            foreach ($now[Sums::UNAPPLIED] as $month) {
                $held = $held->plus($month);
            }
            if (self::onSide($held, -1)->isNegative()) {
                $note .= ' It is below zero here because more was applied in this period than arrived in it: money counted in an earlier period has moved to the lines of its sale.';
            }
            $notes[] = $note;
        }
        $notes = array_merge($notes, $this->openAccountNotes($sums, $request->to, $request->currency));

        if ($job > 0) {
            $notes[] = 'Showing only the lines that name the job ' . (self::jobOptions()[(string) $job] ?? 'chosen') . '.';
        }
        if (($request->filters['columns'] ?? '') === 'month' && !$byMonth) {
            $notes[] = 'This period is longer than ' . self::MAX_MONTHS . ' months, so the total is shown in place of a column a month.';
        }
        if ($byMonth && $request->compareTo !== null) {
            $notes[] = 'The comparison is in the chart; choose Total under Columns to see it beside each account.';
        }

        return $notes;
    }

    // -- Months and sums

    private static function monthKey(string $month): string
    {
        return 'm_' . str_replace('-', '_', $month);
    }

    private static function monthEnd(string $month): string
    {
        return (new \DateTimeImmutable($month . '-01'))->format('Y-m-t');
    }

    /** @param array<string, Money> $figures */
    private static function total(array $figures, Money $zero): Money
    {
        $sum = $zero;
        foreach ($figures as $figure) {
            $sum = $sum->plus($figure);
        }

        return $sum;
    }

    /**
     * @param  array<string, Money> $from
     * @param  array<string, Money> $take
     * @return array<string, Money> one less the other, month by month
     */
    private static function less(array $from, array $take): array
    {
        $out = [];
        foreach ($from as $month => $figure) {
            $out[$month] = isset($take[$month]) ? $figure->minus($take[$month]) : $figure;
        }

        return $out;
    }
}
