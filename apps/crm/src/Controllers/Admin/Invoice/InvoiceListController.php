<?php
// src/Controllers/Admin/Invoice/InvoiceListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Invoice;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Utils\Pagination\PaginatedResult;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\Receipt;
use TSSG\Works\Crm\Model\CreditNote;

/**
 * Invoice list page.
 *
 * Unified list for all invoices. Overdue badge computed at
 * display time. Receipts and Credit Notes pill tabs show
 * their total counts.
 *
 * Two filters arrive from elsewhere (CRM_V2.md 8): client_id, which
 * has no control and comes with a report's link as service_id comes
 * with a service's, and due_range, the Due dropdown, whose buckets an
 * aging report's totals link to.
 */
class InvoiceListController extends AbstractListController
{
    protected function modelClass(): string
    {
        return Invoice::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.invoice.invoice-list';
    }

    protected function pageTitle(): string
    {
        return 'Invoices';
    }

    protected function menuTitle(): string
    {
        return 'All Invoices';
    }

    protected function menuSlug(): string
    {
        return 'tssg-invoices-list';
    }

    protected function getSupportedFilters(): array
    {
        $filters = [
            'search'           => 'search',
            'status'           => 'status',
            'is_recurring'     => 'is_recurring',
            'service_id'       => 'service_id',
            'client_id'        => 'client_id',
            'due_range'        => 'due_range',
            'created_at_range' => 'created_at_range',
        ];

        // Recurring invoices are a paid module: without them every
        // invoice is one-time, so the filter could never narrow.
        if (!Access::carries(Access::FEATURE_RECURRING)) {
            unset($filters['is_recurring']);
        }

        return $filters;
    }

    protected function getListActions(): array
    {
        return [
            [
                'id'    => 'tssg-export-open',
                'label' => 'Export',
                'icon'  => 'dashicons-download',
                'cap'   => Access::CAP_ADMIN,
            ],
        ];
    }

    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        return [
            'canExport'              => Access::can(Access::CAP_ADMIN),
            'consolidationAvailable' => Access::available(Access::FEATURE_CONSOLIDATION),
        ];
    }

    protected function getColumns(): array
    {
        return [
            ['key' => 'title',            'label' => 'Title'],
            [
                'key'          => 'status',
                'label'        => 'Status',
                'callback'     => 'displayStatusLabel',
                'render'       => 'badge',
                'badge_prefix' => 'status',
                'badge_value'  => 'displayStatus',
            ],
            ['key' => 'reference_number', 'label' => 'Ref'],
            ['key' => 'client_id',        'label' => 'Client',   'callback' => 'clientName'],
            ['key' => 'prepared_by',      'label' => 'Preparer', 'callback' => 'preparerName'],
            ['key' => 'total',            'label' => 'Total',    'callback' => 'formattedTotal',   'align' => 'right'],
            ['key' => 'balance_due',      'label' => 'Balance',  'callback' => 'formattedBalance', 'align' => 'right'],
            ['key' => 'due_date',         'label' => 'Due',      'format'   => 'date'],
            ['key' => 'created_at',       'label' => 'Created',  'format'   => 'date'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-invoice-edit';
    }

    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Invoice', 'slug' => 'tssg-invoice-edit'],
        ];
    }

    protected function activityPill(): ?array
    {
        return [
            'label' => 'Invoice Activity',
            'slug'  => 'tssg-invoice-activity',
        ];
    }

    /**
     * The Credit Notes pill goes with the license: a live count
     * beside a page that locks reads as records the reader is
     * being kept from.
     */
    protected function getLogPills(array $viewCounts): array
    {
        $pills = [
            [
                'label' => 'Receipts',
                'slug'  => 'tssg-invoice-receipts',
                'count' => $viewCounts['receipts'] ?? 0,
            ],
        ];

        if (Access::available(Access::FEATURE_CREDIT_NOTES)) {
            $pills[] = [
                'label' => 'Credit Notes',
                'slug'  => 'tssg-invoice-credit-notes',
                'count' => $viewCounts['credit_notes'] ?? 0,
            ];
        }

        return array_merge(parent::getLogPills($viewCounts), $pills);
    }

    protected function activityLogClass(): ?string
    {
        return InvoiceActivityLog::class;
    }

    protected function getViewCounts(): array
    {
        $counts = parent::getViewCounts();
        $counts['receipts']     = Receipt::countAll();
        $counts['credit_notes'] = Access::available(Access::FEATURE_CREDIT_NOTES)
            ? CreditNote::countAll()
            : 0;
        return $counts;
    }
}
