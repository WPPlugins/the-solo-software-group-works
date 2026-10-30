<?php
// src/Handlers/AdjustmentHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Invoice adjustment handler. Admin selects line items to
 * remove; handler deletes them atomically and recomputes
 * totals. Detects overpayment and optionally processes refund.
 *
 * Two-step flow:
 *   1. confirm_refund=0: delete items, recompute, return
 *      overpayment info if detected
 *   2. confirm_refund=1: process the refund (items already
 *      deleted in step 1)
 *
 * Only available on PAID invoices.
 */
final class AdjustmentHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_adjust';
    }
    
    protected static function actions(): array
    {
        return ['tssg_invoice_adjust' => 'handle'];
    }

    public static function handle(): array
    {
        $invoice = self::requireModel(Invoice::class, 'invoice_id');

        if (!$invoice->canAdjust()) {
            throw new AjaxException('Only paid invoices can be adjusted.');
        }

        $originalTotal = self::hasPosted('original_total')
            ? round(self::optionalFloat('original_total'), 2)
            : null;

        $confirmRefund = self::optionalBool('confirm_refund');
        $skipStripe    = self::optionalBool('skip_stripe');

        // Delete selected line items (only on first call)
        if (!$confirmRefund) {
            $itemIds = self::optionalIds('item_ids');

            if (empty($itemIds)) {
                throw new AjaxException('No line items selected.');
            }

            $lineItemRepo = new InvoiceLineItemRepository();
            foreach ($itemIds as $itemId) {
                $lineItemRepo->hardDelete($itemId);
            }

            InvoiceService::recomputeTotals($invoice);
        }

        // Auto-detect Stripe
        $paymentRepo    = new PaymentRepository();
        $stripePayments = $paymentRepo->findStripePayments($invoice->id);
        $hasStripe      = !empty($stripePayments);
        $useStripe      = $hasStripe && !$skipStripe;

        $result = InvoiceRefundService::adjustInvoice(
            $invoice,
            $confirmRefund,
            $useStripe,
            $originalTotal
        );

        if (!$result['success']) {
            throw new AjaxException($result['message'] ?? 'Failed to adjust invoice.');
        }

        $invoice = Invoice::find($invoice->id);

        $response = [
            'message'    => $result['message'],
            'new_status' => $invoice->status ?? '',
            'old_total'  => $result['old_total'] ?? null,
            'new_total'  => $result['new_total'] ?? null,
        ];

        if (isset($result['overpayment']) && $result['overpayment'] > 0) {
            $response['overpayment'] = $result['overpayment'];
            $response['has_stripe']  = $hasStripe;
        }

        return $response;
    }
}
