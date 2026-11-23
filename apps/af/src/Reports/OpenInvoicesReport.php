<?php
// src/Reports/OpenInvoicesReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\OpenItem;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Controllers\Public\GoController;

/**
 * Open Invoices (modules/reports.md 10): every invoice still owed
 * today, the oldest due first, with its client, the day it was
 * issued, the day it is due and what is left on it. A row opens the
 * invoice.
 */
final class OpenInvoicesReport extends OpenDocumentsReport
{
    public static function key(): string
    {
        return 'af_open_invoices';
    }

    public static function title(): string
    {
        return 'Open Invoices';
    }

    public static function icon(): string
    {
        return 'invoice';
    }

    public static function description(): string
    {
        return 'Every invoice still owed today, the oldest due first.';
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

    protected static function dateLabel(): string
    {
        return 'Issued';
    }

    protected static function countLabel(): string
    {
        return 'Open invoices';
    }

    protected static function agingTitle(): string
    {
        return ReceivablesAgingReport::title();
    }

    protected function lists(OpenItem $item): bool
    {
        return $item->docType === Posting::SOURCE_INVOICE;
    }

    protected function partyNames(array $ids): array
    {
        return ReportNames::clients($ids);
    }

    protected function documentUrl(OpenItem $item): string
    {
        return GoController::recordUrl('invoice', $item->docId);
    }
}
