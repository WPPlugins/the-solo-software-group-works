<?php
// src/Reports/ReceivablesAgingReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\OpenItem;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Controllers\Public\GoController;

/**
 * Who owes the business, and for how long (REPORTS.md 4.1): the
 * invoices with a balance on a day, under their clients, a merged
 * client under the one that survives. A deposit invoice is its own
 * row until it is paid, and a final invoice shows what is left after
 * its deposit, which is the CRM's balance due. An invoice opens
 * through the short-link router, a client's total and each bucket's
 * total the invoice list narrowed to them (CRM_V2.md 8).
 */
final class ReceivablesAgingReport extends AgingReport
{
    /** A bucket's column key => the value the invoice list's Due filter takes for it (CRM_V2.md 8). */
    private const DUE_RANGES = [
        'not_due' => 'not_due',
        'd1_30'   => '1_30',
        'd31_60'  => '31_60',
        'd61_90'  => '61_90',
        'over_90' => 'over_90',
    ];

    public static function key(): string
    {
        return 'af_ar_aging';
    }

    public static function title(): string
    {
        return 'Accounts Receivable Aging';
    }

    public static function icon(): string
    {
        return 'report-aging';
    }

    public static function description(): string
    {
        return 'Who owes you, and how long each invoice has been unpaid.';
    }

    public static function group(): string
    {
        return self::GROUP_SALES;
    }

    protected static function side(): string
    {
        return OpenItems::RECEIVABLE;
    }

    protected static function partyLabel(): string
    {
        return 'Client';
    }

    public static function looseLabel(): string
    {
        return 'Entries with no invoice';
    }

    protected static function documentsLabel(): string
    {
        return 'invoices';
    }

    protected static function listTitle(): string
    {
        return OpenInvoicesReport::title();
    }

    protected function partyNames(array $ids): array
    {
        return ReportNames::clients($ids);
    }

    protected function documentUrl(OpenItem $item): string
    {
        return GoController::recordUrl('invoice', $item->docId);
    }

    protected function partyUrl(int $partyId): string
    {
        return $partyId > 0 ? admin_url('admin.php?page=tssg-invoices-list&client_id=' . $partyId) : '';
    }

    protected function bucketUrl(string $bucket): string
    {
        return isset(self::DUE_RANGES[$bucket]) ? admin_url('admin.php?page=tssg-invoices-list&due_range=' . self::DUE_RANGES[$bucket]) : '';
    }

    protected function linkNote(): string
    {
        return 'A total opens the invoice list, which shows what is owed today and not on the day this report was read for.';
    }
}
