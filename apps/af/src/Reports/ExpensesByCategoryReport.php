<?php
// src/Reports/ExpensesByCategoryReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Reports\ReportRequest;

/**
 * Expenses by Category (modules/reports.md 10): what was spent by
 * account, cost of sales and expenses together, on either basis. A
 * category is an account, as the Expenses pages call it. It totals
 * the same two sections of the profit and loss for the window. The
 * chart stacks the months. A row opens the General Ledger for the
 * account, for a person who may open it; the table draws the name as
 * text for anyone else.
 */
final class ExpensesByCategoryReport extends BreakdownReport
{
    /** @var array<int, string> account id => its label, read once */
    private ?array $labels = null;

    public static function key(): string
    {
        return 'af_expenses_by_category';
    }

    public static function title(): string
    {
        return 'Expenses by Category';
    }

    public static function icon(): string
    {
        return 'report-pie';
    }

    public static function description(): string
    {
        return 'What the money was spent on over a period.';
    }

    public static function group(): string
    {
        return self::GROUP_EXPENSES;
    }

    public static function chart(): ?string
    {
        return 'stacked';
    }

    protected static function nameLabel(): string
    {
        return 'Category';
    }

    protected static function namesLabel(): string
    {
        return 'Categories';
    }

    protected static function amountLabel(): string
    {
        return 'Spent';
    }

    protected static function types(): array
    {
        return [Account::TYPE_COST_OF_SALES, Account::TYPE_EXPENSE];
    }

    protected static function creditSide(): bool
    {
        return false;
    }

    protected function figures(Sums $sums, string $from, string $to, ReportRequest $request): array
    {
        return self::fold(
            $sums->movement($from, $to, ['month'], ['types' => self::types()]),
            static fn(array $row): int => (int) $row['account_id']
        );
    }

    protected function names(array $keys): array
    {
        if ($this->labels === null) {
            $this->labels = [];
            foreach ($this->accounts() as $row) {
                $this->labels[(int) $row['account']->id] = self::accountLabel($row['account']);
            }
        }

        $names = [];
        foreach ($keys as $key) {
            $names[$key] = $this->labels[(int) $key] ?? 'Account ' . (int) $key;
        }

        return $names;
    }

    protected function rowUrl(int|string $key, ReportRequest $request): string
    {
        return $this->ledgerUrl((int) $key, $request->from, $request->to);
    }
}
