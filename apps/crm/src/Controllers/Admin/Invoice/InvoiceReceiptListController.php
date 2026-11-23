<?php
// src/Controllers/Admin/Invoice/InvoiceReceiptListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Invoice;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\Receipt;

/**
 * Invoice receipt list page. Hidden page (menuTitle='')
 * accessed via the Receipts pill on the invoice list. Row
 * clicks navigate to the parent invoice edit page via
 * Receipt::editId() returning invoice_id.
 *
 * Display strings come from Receipt model formatters so
 * rows render identically on initial load and ListHandler
 * AJAX partials.
 */
class InvoiceReceiptListController extends AbstractListController
{
    protected function modelClass(): string
    {
        return Receipt::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.invoice.invoice-receipt-list';
    }

    protected function pageTitle(): string
    {
        return 'Payment Receipts';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-invoice-receipts';
    }

    /**
     * The list this one hangs from: opened from an app that places
     * Invoices in its bar, it keeps that app's bar (Apps::wears()).
     */
    public function underSlug(): string
    {
        return 'tssg-invoices-list';
    }

    protected function getSupportedFilters(): array
    {
        return [
            'search' => 'search',
            'method' => 'method',
        ];
    }

    protected function getColumns(): array
    {
        return [
            ['key' => 'reference_number', 'label' => 'Receipt'],
            ['key' => 'invoice_id',       'label' => 'Invoice', 'callback' => 'invoiceRef'],
            ['key' => 'amount',           'label' => 'Amount',  'align'    => 'right'],
            ['key' => 'method',           'label' => 'Method',  'callback' => 'methodLabel',
                'render' => 'badge', 'badge_prefix' => 'method'],
            ['key' => 'created_at',       'label' => 'Date',    'format'   => 'datetime'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-invoice-edit';
    }

    protected function getAddNewOptions(): array
    {
        return [];
    }
}
