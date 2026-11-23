<?php
// src/Reports/SalesByClientReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Reports\ReportRequest;

/**
 * Sales by Client (modules/reports.md 10): income less its contras
 * by the client each line was posted with, a merged client under the
 * one that survives. It totals the profit and loss's Net Sales for
 * the same window on either basis; on a cash basis a client's
 * deposits and credits not yet applied count as that statement
 * counts them. A row opens the invoice list for the client.
 */
final class SalesByClientReport extends BreakdownReport
{
    public static function key(): string
    {
        return 'af_sales_by_client';
    }

    public static function title(): string
    {
        return 'Sales by Client';
    }

    public static function icon(): string
    {
        return 'client';
    }

    public static function description(): string
    {
        return 'Who the sales came from over a period.';
    }

    public static function group(): string
    {
        return self::GROUP_SALES;
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    protected static function nameLabel(): string
    {
        return 'Client';
    }

    protected static function amountLabel(): string
    {
        return 'Sales';
    }

    protected static function types(): array
    {
        return [Account::TYPE_INCOME];
    }

    protected static function creditSide(): bool
    {
        return true;
    }

    protected function figures(Sums $sums, string $from, string $to, ReportRequest $request): array
    {
        return self::fold(
            $sums->movement($from, $to, ['client', 'month'], ['types' => self::types()]),
            static fn(array $row): int => (int) $row['client']
        );
    }

    protected function names(array $keys): array
    {
        return ReportNames::clients(array_map('intval', $keys)) + [0 => 'No client'];
    }

    protected function rowUrl(int|string $key, ReportRequest $request): string
    {
        return (int) $key > 0 ? admin_url('admin.php?page=tssg-invoices-list&client_id=' . (int) $key) : '';
    }

    protected function notes(ReportRequest $request, array $keys): array
    {
        // Income never holds the tax charged with it, so a client's
        // figure here is below what their invoices asked for.
        $notes = ['Sales are before sales tax, which is owed to the tax agency and is no income.'];
        if (in_array(0, $keys, true)) {
            $notes[] = 'No client is income posted with no client on its line: an entry made by hand, or a statement line.';
        }

        return $notes;
    }
}
