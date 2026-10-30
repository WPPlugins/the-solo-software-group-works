<?php
// src/Handlers/RefundRequestHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractPublicAjaxHandler;
use TSSG\Works\Handlers\VerifiesPublicToken;

/**
 * AJAX handler for client-initiated refund requests.
 *
 * Action: tssg_invoice_request_refund (nopriv)
 *
 * Called from the public invoice page when a client clicks
 * "Request Refund". Clients are unauthenticated, so the request
 * authenticates with the invoice public_token through the shared
 * VerifiesPublicToken trait; the page nonce every public call
 * carries rides along for freshness.
 *
 * Creates a pending refund Payment record or auto-approves
 * based on settings.
 */
final class RefundRequestHandler extends AbstractPublicAjaxHandler
{
    use VerifiesPublicToken;

    protected static function actions(): array
    {
        return ['tssg_invoice_request_refund' => 'handle'];
    }

    public static function handle(): void
    {
        $invoiceId   = self::optionalInt('invoice_id');
        $publicToken = self::publicToken();

        if (!$invoiceId || $publicToken === '') {
            wp_send_json_error([
                'message' => 'Invalid request.',
            ]);
        }

        $invoice = self::requireTokenMatch(
            Invoice::find($invoiceId),
            $publicToken,
            'Invoice not found.'
        );

        if (!$invoice->canRequestRefund()) {
            wp_send_json_error([
                'message' => 'Refund requests are not available for this invoice.',
            ]);
        }

        $reason = self::optionalTextarea('reason');
        $amount = FormatUtils::parseAmount(self::optionalString('amount'));

        // Default amount to full amount_paid if partial refunds not allowed
        $allowPartial = (bool) Settings::get(SettingKeys::ALLOW_PARTIAL_REFUNDS, true);

        if (!$allowPartial || $amount === null) {
            $amount = $invoice->refundableAmount();
        }

        $result = InvoiceRefundService::requestRefund($invoice, [
            'amount' => $amount,
            'reason' => $reason,
        ]);

        if (!$result['success']) {
            wp_send_json_error([
                'message' => $result['message'] ?? 'Failed to submit refund request.',
            ]);
        }

        wp_send_json_success([
            'message' => $result['message'],
        ]);
    }
}
