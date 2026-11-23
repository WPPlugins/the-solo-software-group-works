<?php
// src/Reports/CashFlowReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Reports\Reports;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * Where the money went over a window, by the indirect method
 * (REPORTS.md 3.3, modules/reports.md 10): Net Profit, then the
 * change in every balance sheet account that is not cash, each shown
 * as what it did to cash, under operating, investing and financing by
 * the account's subtype. It ends on the change in the bank,
 * undeposited and clearing accounts, which the three sections add up
 * to because every entry balances; a note says so if they ever do
 * not. Accrual only: the statement exists to explain how accrual
 * profit became cash.
 */
final class CashFlowReport extends BooksReport
{
    /** The asset subtypes that are money itself. */
    private const CASH = ['bank', 'undeposited', 'clearing'];

    /** Subtype => the section its change is listed under. Every equity subtype is financing. */
    private const SECTIONS = [
        'receivable'          => 'operating',
        'current_asset'       => 'operating',
        'payable'             => 'operating',
        'credit_card'         => 'operating',
        'tax_payable'         => 'operating',
        'deposits'            => 'operating',
        'credits'             => 'operating',
        'current_liability'   => 'operating',
        'fixed_asset'         => 'investing',
        'other_asset'         => 'investing',
        'long_term_liability' => 'financing',
    ];

    private const HEADINGS = [
        'operating' => ['Operating activities', 'Net cash from operating activities'],
        'investing' => ['Investing activities', 'Net cash from investing activities'],
        'financing' => ['Financing activities', 'Net cash from financing activities'],
    ];

    public static function key(): string
    {
        return 'af_cash_flow';
    }

    public static function title(): string
    {
        return 'Cash Flow Statement';
    }

    public static function icon(): string
    {
        return 'report-flow';
    }

    public static function description(): string
    {
        return 'How profit became cash: what the business earned, spent, bought and took out.';
    }

    public static function group(): string
    {
        return self::GROUP_STATEMENTS;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    public static function aiRows(): int
    {
        return 100;
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $ledger = new LedgerQuery();
        $zero   = self::zero($request);
        $moved  = [];
        $months = [];

        foreach ($ledger->movement($request->from, $request->to, ['month']) as $row) {
            $accountId                          = (int) $row['account_id'];
            $moved[$accountId]                  = ($moved[$accountId] ?? $zero)->plus($row['net']);
            $months[(string) $row['month']][$accountId] = $row['net'];
        }

        $profit   = $zero;
        $cash     = $zero;
        $lines    = ['operating' => [], 'investing' => [], 'financing' => []];
        $cashIds  = [];

        foreach ($this->accounts() as $chartRow) {
            $account   = $chartRow['account'];
            $accountId = (int) $account->id;
            $net       = $moved[$accountId] ?? $zero;

            if ($account->isProfitAndLoss()) {
                $profit = $profit->minus($net);
                continue;
            }
            if ((string) $account->type === Account::TYPE_ASSET && in_array((string) $account->subtype, self::CASH, true)) {
                $cashIds[$accountId] = true;
                $cash                = $cash->plus($net);
                continue;
            }
            if ($net->isZero()) {
                continue;
            }

            $section           = (string) $account->type === Account::TYPE_EQUITY ? 'financing' : (self::SECTIONS[(string) $account->subtype] ?? 'operating');
            $lines[$section][] = [self::accountLabel($account), $net->negate(), $accountId];
        }

        $rows   = [];
        $totals = [];
        foreach (self::HEADINGS as $section => [$heading, $totalLabel]) {
            $rows[] = new ReportRow('header', ['account' => $heading]);
            $sum    = $zero;

            if ($section === 'operating') {
                $rows[] = new ReportRow('detail', ['account' => 'Net Profit', 'amount' => $profit->toDecimal()], Reports::url(ProfitAndLossReport::key(), ['from' => $request->from, 'to' => $request->to, 'basis' => self::BASIS_ACCRUAL]), 1);
                $sum    = $profit;
            }
            foreach ($lines[$section] as [$label, $effect, $accountId]) {
                $rows[] = new ReportRow('detail', ['account' => 'Change in ' . $label, 'amount' => $effect->toDecimal()], $this->ledgerUrl($accountId, $request->from, $request->to), 1);
                $sum    = $sum->plus($effect);
            }

            $totals[$section] = $sum;
            $rows[]           = new ReportRow('subtotal', ['account' => $totalLabel, 'amount' => $sum->toDecimal()]);
        }

        $change = $totals['operating']->plus($totals['investing'])->plus($totals['financing']);
        $rows[] = new ReportRow('total', ['account' => 'Net change in cash', 'amount' => $change->toDecimal()]);

        // The cash accounts themselves, as the sheet reads them the day
        // before the window and on its last day.
        $before = (new \DateTimeImmutable($request->from))->modify('-1 day')->format('Y-m-d');
        $start  = $zero;
        $end    = $zero;
        foreach ($ledger->balances($before) as $accountId => $balance) {
            $start = isset($cashIds[$accountId]) ? $start->plus($balance) : $start;
        }
        foreach ($ledger->balances($request->to) as $accountId => $balance) {
            $end = isset($cashIds[$accountId]) ? $end->plus($balance) : $end;
        }
        $rows[] = new ReportRow('header', ['account' => 'Cash']);
        $rows[] = new ReportRow('detail', ['account' => 'Cash at the start', 'amount' => $start->toDecimal()], '', 1);
        $rows[] = new ReportRow('detail', ['account' => 'Cash at the end', 'amount' => $end->toDecimal()], '', 1);

        $notes = ['Accrual basis. Each line is what the change in that account did to cash: a receivable that grew is money not yet collected.'];
        if ($change->compare($cash) !== 0) {
            $notes[] = 'The sections add to ' . FormatUtils::currency($change->toDecimal(), $request->currency) . ' and the cash accounts moved by '
                . FormatUtils::currency($cash->toDecimal(), $request->currency) . '. An entry does not balance; check the Journal.';
        }

        return new ReportResult(
            columns: [new ReportColumn('account', 'Activity'), new ReportColumn('amount', 'Amount', 'money', 'right')],
            rows: $rows,
            totals: ['amount' => $change->toDecimal()],
            chart: $this->series(self::monthsOf($request->from, $request->to), $months, $cashIds, $zero),
            notes: $notes,
            figures: [
                ['label' => 'Operating', 'value' => $totals['operating']->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Investing', 'value' => $totals['investing']->toDecimal(), 'tone' => 'grey'],
                ['label' => 'Financing', 'value' => $totals['financing']->toDecimal(), 'tone' => 'grey'],
                ['label' => 'Net change in cash', 'value' => $change->toDecimal(), 'tone' => $change->isNegative() ? 'red' : 'teal'],
            ],
            chartOptions: ['type' => 'money', 'palette' => 'diverging'],
        );
    }

    /**
     * The change in the cash accounts each month of the window, as
     * bars from zero, a month with no movement at nothing. A window
     * of one month has no bars to set side by side.
     *
     * @param  list<string>                     $months every month of the window
     * @param  array<string, array<int, Money>> $moved  month => account => movement
     * @param  array<int, true>                 $cashIds
     * @return array<string, array<string, string>>
     */
    private function series(array $months, array $moved, array $cashIds, Money $zero): array
    {
        if (count($months) < 2) {
            return [];
        }

        $values = [];
        foreach ($months as $month) {
            $sum = $zero;
            foreach ($moved[$month] ?? [] as $accountId => $net) {
                $sum = isset($cashIds[$accountId]) ? $sum->plus($net) : $sum;
            }
            $values[FormatUtils::date($month . '-01', 'M Y')] = $sum->toDecimal();
        }

        return ['Net change in cash' => $values];
    }
}
