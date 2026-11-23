<?php
// src/Reports/UnpaidBillsReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\OpenItem;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Af\Model\Posting;

/**
 * Unpaid Bills (modules/reports.md 10): every bill still owed
 * today, the oldest due first, with its vendor, its date, the day
 * it is due and what is left on it. A row opens the bill, which is
 * where Record payment is. What is owed on an expense a team member
 * paid is on the aging and not here, since it is no bill.
 */
final class UnpaidBillsReport extends OpenDocumentsReport
{
    public static function key(): string
    {
        return 'af_unpaid_bills';
    }

    public static function title(): string
    {
        return 'Unpaid Bills';
    }

    public static function icon(): string
    {
        return 'expenses';
    }

    public static function description(): string
    {
        return 'Every bill still owed today, the oldest due first.';
    }

    public static function group(): string
    {
        return self::GROUP_EXPENSES;
    }

    protected static function side(): string
    {
        return OpenItems::PAYABLE;
    }

    protected static function partyLabel(): string
    {
        return 'Vendor';
    }

    protected static function dateLabel(): string
    {
        return 'Bill date';
    }

    protected static function countLabel(): string
    {
        return 'Unpaid bills';
    }

    protected static function agingTitle(): string
    {
        return PayablesAgingReport::title();
    }

    protected function lists(OpenItem $item): bool
    {
        return $item->docType === Posting::SOURCE_BILL;
    }

    protected function partyNames(array $ids): array
    {
        return ReportNames::vendors($ids);
    }

    protected function documentUrl(OpenItem $item): string
    {
        return Posting::sourceAdminUrl($item->docType, $item->docId);
    }
}
