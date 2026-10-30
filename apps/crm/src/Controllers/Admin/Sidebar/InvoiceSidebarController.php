<?php
// src/Controllers/Admin/Sidebar/InvoiceSidebarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Sidebar;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Service\StripeService;
use TSSG\Works\Crm\Controllers\Admin\Traits\ResolvesMeetingState;
use TSSG\Works\Controllers\Admin\Sidebar\AbstractSidebarController;

/**
 * Sidebar data for invoice edit pages.
 *
 * Invoice context resolves Client, Sender, Branding,
 * Links, and Invoice tag groups. Admin-recipient templates
 * are excluded since the sidebar sends to clients.
 */
class InvoiceSidebarController extends AbstractSidebarController
{
    use ResolvesMeetingState;

    public function getData(): array
    {
        $invoice = $this->model;
        $isChild = $invoice->isRecurringChild();

        // The source is the invoice itself for a standalone recurring
        // invoice, or its parent for a generated child. Resolving it
        // for both cases lets a standalone source show its own skip
        // and disable controls.
        $source = $isChild
            ? Invoice::find($invoice->recurring_source_id)
            : $invoice;

        $client    = InvoiceService::resolveClient($invoice->client_id);
        $recipient = InvoiceService::resolveRecipient($invoice, $client);

        return [
            'notifiers'       => $this->loadNotifiers('invoice'),
            'activity'        => $this->loadActivity(),
            'meetingState'    => $this->buildMeetingState(),
            'sendRecipient'   => $this->sendRecipient($recipient),
            'recurringId'     => $isChild
                ? $invoice->recurring_source_id
                : $invoice->id,
            'sourceInvoice'   => $source,
            'serviceLinked'   => $source ? !empty($source->recurring_service_id) : false,
            'showRecurring'   => $isChild
                ? (bool) $invoice->recurring_source_id
                : $invoice->isRecurring(),
            'stripeConfigured' => StripeService::isConfigured(),
        ];
    }

    /**
     * Exclude admin-recipient notifiers from the sidebar
     * dropdown. The sidebar sends to clients only.
     */
    protected function applyNotifierFilters(array $notifiers): array
    {
        return array_values(array_filter(
            $notifiers,
            fn($n) => ($n->recipient_type ?? '') !== 'admin'
        ));
    }
}
