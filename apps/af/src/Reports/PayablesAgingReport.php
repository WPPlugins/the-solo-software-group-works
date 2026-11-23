<?php
// src/Reports/PayablesAgingReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\OpenItem;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Af\Model\Posting;

/**
 * Whom the business owes, and for how long (REPORTS.md 4.2): the
 * bills with a balance on a day, under their vendors, and what a
 * team member fronted and has not been paid back, under the vendor
 * row that stands for them. A bill or an expense opens its own page,
 * a vendor's total the vendor.
 */
final class PayablesAgingReport extends AgingReport
{
    public static function key(): string
    {
        return 'af_ap_aging';
    }

    public static function title(): string
    {
        return 'Accounts Payable Aging';
    }

    public static function icon(): string
    {
        return 'report-aging';
    }

    public static function description(): string
    {
        return 'What you owe, and how long each bill has been unpaid.';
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

    public static function looseLabel(): string
    {
        return 'Entries with no bill';
    }

    protected static function documentsLabel(): string
    {
        return 'bills';
    }

    protected static function listTitle(): string
    {
        return UnpaidBillsReport::title();
    }

    protected function partyNames(array $ids): array
    {
        return ReportNames::vendors($ids);
    }

    protected function documentUrl(OpenItem $item): string
    {
        return Posting::sourceAdminUrl($item->docType, $item->docId);
    }

    protected function partyUrl(int $partyId): string
    {
        return $partyId > 0 ? admin_url('admin.php?page=tssg-vendor-edit&id=' . $partyId) : '';
    }

    protected function bucketUrl(string $bucket): string
    {
        return '';
    }

    protected function linkNote(): string
    {
        return '';
    }
}
