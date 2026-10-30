<?php
// src/Controllers/Admin/Invoice/InvoiceActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Invoice;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;
use TSSG\Works\Crm\Model\InvoiceActivityLog;

/**
 * Invoice activity log list page.
 * Accessed via the Activity pill on invoices list.
 */
class InvoiceActivityListController
    extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return InvoiceActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Invoice Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-invoice-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-invoices-list';
    }

    protected function backLabel(): string
    {
        return 'Invoices';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of all invoice events'
            . ' including sends, payments, and status'
            . ' changes.';
    }
}
