<?php
// src/Handlers/RefundHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Service\CreditNoteService;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * All refund operations: admin-initiated issue from the
 * refund modal, and approve/deny of client refund
 * requests.
 */
final class RefundHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_issue_refund';
    }

    protected static function actions(): array
    {
        return [
            'tssg_invoice_issue_refund'  => 'issueRefund',
            'tssg_invoice_approve_refund' => 'approve',
            'tssg_invoice_deny_refund'    => 'deny',
        ];
    }

    // -- Admin-initiated refund

    public static function issueRefund(): array
    {
        $invoice = self::requireModel(Invoice::class, 'invoice_id');

        if (!$invoice->canRefund()) {
            throw new AjaxException('This invoice cannot be refunded in its current status.');
        }

        $amount = FormatUtils::parseAmount(self::optionalString('amount'));
        if ($amount === null || $amount <= 0) {
            throw new AjaxException('Please enter a valid refund amount.');
        }

        // Report the ceiling that was tested, not the invoice balance:
        // a paid invoice has a zero balance and the old message read
        // "exceeds the refundable balance ($0.00)" on every rejection.
        $maxRefundable = InvoiceRefundService::refundableCeiling($invoice);
        if ($amount > $maxRefundable + 0.01) {
            throw new AjaxException(
                'Amount exceeds the refundable balance ('
                . FormatUtils::currency($maxRefundable, $invoice->effectiveCurrency())
                . ').'
            );
        }

        $reason = self::optionalTextarea('reason');
        $useStripe = self::resolveStripeUsage($invoice->id);

        $result = InvoiceRefundService::issueRefund($invoice, [
            'amount'       => $amount,
            'reason'       => $reason,
            'use_stripe'   => $useStripe,
            'recorded_by'  => get_current_user_id(),
            'requested_by' => 'admin',
            'source'       => 'admin',
        ]);

        if (!$result['success']) {
            throw new AjaxException($result['message'] ?? 'Failed to process refund.');
        }

        $disposition = self::applyCreditDisposition(
            $invoice,
            self::optionalKey('credit_disposition')
        );

        $invoice = Invoice::find($invoice->id);

        return [
            'message'    => trim($result['message'] . ' ' . $disposition),
            'payment_id' => $result['payment_id'] ?? null,
            'new_status' => $invoice->status ?? '',
        ];
    }

    /**
     * Act on the credits this invoice carries, per the choice made in
     * the refund modal.
     *
     * Covers both credits applied to the invoice and credits the
     * invoice issued that are still available, because a refund changes
     * what both are worth. Nothing here fires on its own: 'keep', an
     * absent value, and an unrecognised one all mean leave the credit
     * as it stands, so a refund can only end a credit when someone
     * asked it to.
     *
     * Runs only after the refund itself succeeded, so a failed refund
     * never disturbs a credit.
     *
     * Returns a sentence to append to the refund's own message, or an
     * empty string when nothing was touched.
     */
    private static function applyCreditDisposition(
        Invoice $invoice,
        string $disposition
    ): string {
        if (!in_array($disposition, ['void', 'refund'], true)) {
            return '';
        }

        $invoiceId = (int) $invoice->id;
        $note      = 'Invoice ' . ($invoice->reference_number ?? $invoiceId) . ' refunded';

        $credits = array_merge(
            CreditNote::findByAppliedInvoice($invoiceId),
            CreditNote::findBySourceInvoice($invoiceId, CreditNote::STATUS_AVAILABLE)
        );

        $handled = [];
        $kept    = [];

        // Credit rows only exist where the module shipped; a build
        // without it (the free build) has none to settle.
        if ($credits !== [] && !class_exists(CreditNoteService::class)) {
            $credits = [];
        }

        foreach ($credits as $credit) {
            // Both endings need the credit off the invoice first, or it
            // keeps crediting a balance against a note that no longer
            // stands. An already-available credit is a no-op here.
            if ($credit->isApplied()) {
                // A credit whose money backs credit on account drawn from
                // this invoice stays where it is: the refund already went
                // through, and the credit in use keeps it (INVOICES.md,
                // Credit on Account).
                try {
                    CreditNoteService::unapply($credit, $invoice);
                } catch (\InvalidArgumentException $e) {
                    continue;
                }
            }

            // A goodwill credit is never paid out: Refund takes it off
            // the invoice and leaves it on the account, as Keep would.
            if ($disposition === 'refund' && $credit->isGoodwill()) {
                $kept[] = (string) $credit->reference_number;
                continue;
            }

            $done = $disposition === 'void'
                ? CreditNoteService::void($credit, $note)
                : CreditNoteService::refund($credit, $note);

            if ($done) {
                $handled[] = (string) $credit->reference_number;
            }
        }

        $said = [];

        if ($handled !== []) {
            $said[] = $disposition === 'void'
                ? 'Credit ' . implode(', ', $handled) . ' voided.'
                : 'Credit ' . implode(', ', $handled) . ' refunded to the client.';
        }

        if ($kept !== []) {
            $said[] = implode(', ', $kept)
                . (count($kept) === 1
                    ? ' is a goodwill credit and stays on the account. It comes off an invoice and is never paid out.'
                    : ' are goodwill credits and stay on the account. Each comes off an invoice and is never paid out.');
        }

        return implode(' ', $said);
    }

    // -- Client refund request approval/denial

    public static function approve(): array
    {
        $payment = self::requireModel(Payment::class, 'payment_id');

        if (!$payment->isPending() || !$payment->isRefund()) {
            throw new AjaxException('Pending refund request not found.');
        }

        $useStripe = self::resolveStripeUsage($payment->invoice_id);

        $result = InvoiceRefundService::approveRefund($payment->id, $useStripe);

        if (!$result['success']) {
            throw new AjaxException($result['message'] ?? 'Failed to approve refund.');
        }

        return ['message' => $result['message']];
    }

    public static function deny(): array
    {
        $payment = self::requireModel(Payment::class, 'payment_id');
        $denialReason = self::optionalTextarea('denial_reason');
        $result = InvoiceRefundService::denyRefund($payment->id, $denialReason);

        if (!$result['success']) {
            throw new AjaxException($result['message'] ?? 'Failed to deny refund.');
        }

        return ['message' => $result['message']];
    }

    // -- Helpers

    /**
     * Check for Stripe payments on the invoice and
     * respect the skip_stripe override.
     */
    private static function resolveStripeUsage(int $invoiceId): bool
    {
        $paymentRepo    = new PaymentRepository();
        $stripePayments = $paymentRepo->findStripePayments($invoiceId);
        $skipStripe     = self::optionalBool('skip_stripe');

        return !empty($stripePayments) && !$skipStripe;
    }
}
