<?php
// src/Reports/ScheduleCReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Tax\YearEnd\ScheduleC;
use TSSG\Works\Af\Tax\YearEnd\ScheduleCFigures;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\Money;

/**
 * The Schedule C Summary (modules/reports.md 10): a fiscal year on
 * the lines of the form, a Cash column and an Accrual column side by
 * side, the accounts behind each line under it, and the accounts
 * with a figure and no line last. Both columns are YearEnd\ScheduleC,
 * which the Year-end tab reads too, so the sheet and the tab cannot
 * disagree, and each column's net is the profit and loss for the
 * year on that basis. A chart with no tax lines reads by group.
 *
 * The report draws both bases at once, so it offers no basis toggle.
 * An account opens its General Ledger for the year.
 */
final class ScheduleCReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_schedule_c';
    }

    public static function title(): string
    {
        return 'Schedule C Summary';
    }

    public static function icon(): string
    {
        return 'report-form';
    }

    public static function description(): string
    {
        return 'The year on the lines of Schedule C, on a cash basis and on accrual.';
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

    public static function aiRows(): int
    {
        return 100;
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $both    = ScheduleC::sideBySide($request->year);
        $accrual = $both['accrual'];
        $cash    = $both['cash'];
        $byLine  = $accrual->hasLines || $cash->hasLines;
        $rows    = $byLine ? $this->lineRows($request, $both['lines'], $both['unmapped']) : $this->groupRows($accrual, $cash);

        $rows[] = new ReportRow('total', ['line' => 'Net profit or loss', 'cash' => $cash->netProfit->toDecimal(), 'accrual' => $accrual->netProfit->toDecimal()]);

        $notes = ['Cash counts income when it is paid and a bill when it is paid; accrual counts each when it is invoiced or billed.'];
        if (!$byLine) {
            $notes[] = 'This chart carries no Schedule C lines, so the year reads by group. An account takes its line on its own page.';
        } elseif ($both['unmapped'] !== []) {
            $notes[] = 'An account under No Schedule C line has a figure and no line. Choose its line on the account\'s page and it lands on the form.';
        }

        return new ReportResult(
            columns: [
                new ReportColumn('line', 'Line'),
                new ReportColumn('cash', 'Cash', 'money', 'right'),
                new ReportColumn('accrual', 'Accrual', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['cash' => $cash->netProfit->toDecimal(), 'accrual' => $accrual->netProfit->toDecimal()],
            notes: $notes,
            figures: [
                ['label' => 'Net profit, cash', 'value' => $cash->netProfit->toDecimal(), 'tone' => $cash->netProfit->isNegative() ? 'red' : 'teal'],
                ['label' => 'Net profit, accrual', 'value' => $accrual->netProfit->toDecimal(), 'tone' => $accrual->netProfit->isNegative() ? 'red' : 'gold'],
            ],
        );
    }

    /**
     * A row a line in the form's order, the accounts behind it
     * beneath, then the accounts no line holds.
     *
     * @param  list<array{line: string, label: string, accrual: Money, cash: Money, last: Money, accounts: list<array{id: int, name: string, accrual: Money, cash: Money}>}> $lines
     * @param  list<array{id: int, name: string, accrual: Money, cash: Money}>                                                                                             $unmapped
     * @return list<ReportRow>
     */
    private function lineRows(ReportRequest $request, array $lines, array $unmapped): array
    {
        $rows = [];
        foreach ($lines as $line) {
            // ScheduleC keeps a line for last year's figure alone, which this sheet does not show.
            if ($line['cash']->isZero() && $line['accrual']->isZero() && $line['accounts'] === []) {
                continue;
            }

            $rows[] = new ReportRow('subtotal', ['line' => 'Line ' . $line['line'] . ': ' . $line['label'], 'cash' => $line['cash']->toDecimal(), 'accrual' => $line['accrual']->toDecimal()]);
            foreach ($line['accounts'] as $account) {
                $rows[] = $this->accountRow($request, $account['id'], $account['name'], $account['cash'], $account['accrual']);
            }
        }

        if ($unmapped !== []) {
            $rows[] = new ReportRow('header', ['line' => 'No Schedule C line']);
            foreach ($unmapped as $account) {
                $rows[] = $this->accountRow($request, $account['id'], $account['name'], $account['cash'], $account['accrual']);
            }
        }

        return $rows;
    }

    /**
     * The year by group, where the chart carries no tax line.
     *
     * @return list<ReportRow>
     */
    private function groupRows(ScheduleCFigures $accrual, ScheduleCFigures $cash): array
    {
        $rows = [];
        foreach ($accrual->groups as $type => $group) {
            $rows[] = new ReportRow('detail', [
                'line'    => $group['label'],
                'cash'    => isset($cash->groups[$type]) ? $cash->groups[$type]['amount']->toDecimal() : null,
                'accrual' => $group['amount']->toDecimal(),
            ]);
        }

        return $rows;
    }

    private function accountRow(ReportRequest $request, int $accountId, string $name, Money $cash, Money $accrual): ReportRow
    {
        return new ReportRow('detail', ['line' => $name, 'cash' => $cash->toDecimal(), 'accrual' => $accrual->toDecimal()], $this->ledgerUrl($accountId, $request->from, $request->to), 1);
    }
}
