<?php
// src/Handlers/AdjustmentHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceLineItem;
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
 *   1. confirm_refund=0: delete items, recompute, return the
 *      credit on account left and the part this invoice's own
 *      payments can refund
 *   2. confirm_refund=1: refund that part (items already
 *      deleted in step 1)
 *
 * Only available on PAID invoices.
 *
 * The old total is the invoice's own, read before a line goes, and
 * the confirm pass refunds only what a first pass by the same person
 * left waiting, recorded for a quarter of an hour. Both were the
 * browser's: the log took any old total it named, and a confirm pass
 * sent on its own refunded credit the client had kept on account,
 * past the question a sourced credit's refund asks (security pass 5,
 * R12 4).
 */
final class AdjustmentHandler extends AbstractAjaxHandler
{
    /** How long a first pass's overpayment waits for its confirm pass. */
    private const PENDING_TTL = 15 * MINUTE_IN_SECONDS;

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

        $confirmRefund = self::optionalBool('confirm_refund');
        $skipStripe    = self::optionalBool('skip_stripe');
        $pendingKey    = 'tssg_works_crm_adjust_' . (int) $invoice->id . '_' . get_current_user_id();

        if ($confirmRefund) {
            $originalTotal = get_transient($pendingKey);
            delete_transient($pendingKey);

            if ($originalTotal === false) {
                throw new AjaxException('Nothing from an adjustment is waiting to be refunded. Use Issue Refund for credit on account.');
            }

            $originalTotal = round((float) $originalTotal, 2);
        } else {
            $originalTotal = round((float) ($invoice->total ?? 0), 2);
        }

        // Delete selected line items (only on first call)
        if (!$confirmRefund) {
            $itemIds = self::optionalIds('item_ids');

            if (empty($itemIds)) {
                throw new AjaxException('No line items selected.');
            }

            // Every id is a line of this invoice, checked before
            // one is removed: the ids are the browser's, and a line
            // is deleted for good. Until pass 5 of the security
            // review a posted id removed that line from whichever
            // invoice held it, whose total then stood over nothing.
            foreach ($itemIds as $itemId) {
                $line = InvoiceLineItem::find((int) $itemId);

                if (!$line instanceof InvoiceLineItem || (int) $line->invoice_id !== (int) $invoice->id) {
                    throw new AjaxException('Choose line items of this invoice.');
                }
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
            $response['refundable']  = $result['refundable'] ?? 0;
            $response['reference']   = $result['reference'] ?? '';
            $response['has_stripe']  = $hasStripe;

            // What the prompt's Refund confirms: this pass's old total,
            // for this person, for a while.
            if (!$confirmRefund && (float) $response['refundable'] > 0) {
                set_transient($pendingKey, $originalTotal, self::PENDING_TTL);
            }
        }

        return $response;
    }
}
