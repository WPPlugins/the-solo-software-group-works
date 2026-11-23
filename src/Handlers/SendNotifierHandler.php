<?php
// src/Handlers/SendNotifierHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Apps\Apps;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Service\NotificationService;

/**
 * Send a notifier to a client from the edit page sidebar.
 * Thin wrapper around NotificationService::sendAdHoc().
 *
 * Resolves recipient via two paths:
 *   1. invoice_id provided   -> recipient is the invoice's
 *                               client, with invoice context
 *                               injected into merge tags
 *                               (payment_link extraCtx)
 *   2. otherwise              -> recipient is the client
 *                               referenced directly by
 *                               model_class + model_id
 *
 * The service handles the unresolved-tag pre-check that used
 * to live here, plus channel dispatch and log writing.
 */
final class SendNotifierHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_send_notifier';
    }

    protected static function actions(): array
    {
        return ['tssg_send_notifier' => 'handle'];
    }

    public static function handle(): array
    {
        $notifierId   = self::requireInt('notifier_id');
        $notifierType = self::optionalKey('notifier_type');

        if ($notifierType !== 'email' && $notifierType !== 'mms') {
            throw new AjaxException('Missing or invalid notifier type.');
        }

        [$client, $invoice] = self::resolveContext();

        $objects  = ['client' => $client];
        $extraCtx = [];

        if ($invoice) {
            $objects['invoice'] = $invoice;
            $paymentLink = $invoice->publicUrl();
            if ($paymentLink) {
                $extraCtx['payment_link'] = $paymentLink;
            }
        }

        $result = NotificationService::sendAdHoc(
            $notifierId,
            $client,
            $objects,
            $extraCtx
        );

        if (!$result['success']) {
            throw new AjaxException(
                $result['error'] ?? 'Failed to send.'
            );
        }

        $label = $notifierType === 'email'
            ? (string) ($client->email ?? '')
            : (string) ($client->phone ?? '');

        return [
            'message' => ucfirst($notifierType) . ' sent to ' . $label,
        ];
    }

    /**
     * Resolve the recipient client and optional invoice
     * context from POST.
     *
     * @return array{0: AbstractClient, 1: ?Invoice}
     */
    private static function resolveContext(): array
    {
        $client    = null;
        $invoice   = null;
        $invoiceId = self::optionalInt('invoice_id');

        if ($invoiceId) {
            // The handler is core's, so no app's grant stands in front
            // of it, and an invoice named by id passes no posted class
            // through resolveModelClass(), where the other path meets
            // that grant. Asked here, before anything is loaded: until
            // pass 5 a person with Books and not the CRM sent a notice
            // to any client by naming an invoice.
            if (!Apps::holds(Invoice::class)) {
                throw new AjaxException('You do not have access to the app this record belongs to.', 403);
            }

            $invoice = Invoice::find($invoiceId);
            if ($invoice && $invoice->client_id) {
                $client = AbstractClient::resolveById($invoice->client_id);
            }
        }

        if (!$client) {
            $modelClass = self::requireModelClass();
            $modelId    = self::requireInt('model_id');
            $client     = $modelClass::find($modelId);
        }

        if (!$client) {
            throw new AjaxException('Client not found.', 404);
        }

        return [$client, $invoice];
    }
}
