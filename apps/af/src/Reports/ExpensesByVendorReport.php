<?php
// src/Reports/ExpensesByVendorReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Reports\ReportRequest;

/**
 * Expenses by Vendor (modules/reports.md 10): cost of sales and
 * expense lines by the vendor each was posted with, on either basis.
 * It totals the profit and loss's cost of sales and expenses for the
 * window. The chart stacks the months, the four largest vendors and
 * Other. A row opens the Expenses page for the vendor.
 */
final class ExpensesByVendorReport extends BreakdownReport
{
    public static function key(): string
    {
        return 'af_expenses_by_vendor';
    }

    public static function title(): string
    {
        return 'Expenses by Vendor';
    }

    public static function icon(): string
    {
        return 'vendors';
    }

    public static function description(): string
    {
        return 'Who the money went to over a period.';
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
        return 'Vendor';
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
            $sums->movement($from, $to, ['vendor', 'month'], ['types' => self::types()]),
            static fn(array $row): int => (int) $row['vendor']
        );
    }

    protected function names(array $keys): array
    {
        return ReportNames::vendors(array_map('intval', $keys)) + [0 => 'No vendor'];
    }

    protected function rowUrl(int|string $key, ReportRequest $request): string
    {
        return (int) $key > 0 ? admin_url('admin.php?page=tssg-expenses-list&vendor_id=' . (int) $key) : '';
    }

    protected function notes(ReportRequest $request, array $keys): array
    {
        return in_array(0, $keys, true) ? ['No vendor is a cost posted with no vendor on its line: mileage, an entry made by hand, or a statement line categorized without one.'] : [];
    }
}
