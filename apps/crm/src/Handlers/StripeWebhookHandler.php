<?php
// src/Handlers/StripeWebhookHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Crm\Service\StripeService;
use TSSG\Works\Crm\Service\StripeSettlement;
use TSSG\Works\Handlers\AbstractWebhookHandler;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\StripeAmount;

/**
 * Stripe webhook handler.
 *
 * Route: ?tssg_stripe_webhook=1
 *
 * Events:
 *   - checkout.session.completed (payment success)
 *   - checkout.session.async_payment_succeeded (delayed methods settle)
 *   - charge.refunded (refund from Stripe dashboard)
 *
 * Checkout methods resolve from the merchant's Stripe dashboard, so
 * delayed methods (bank debits and similar) can appear without any
 * plugin config. Those fire completed with payment_status unpaid and
 * settle later via async_payment_succeeded; the settlement gate keeps
 * the payment unrecorded until the money is confirmed.
 */
final class StripeWebhookHandler extends AbstractWebhookHandler
{
    protected static function queryParam(): string
    {
        return 'tssg_stripe_webhook';
    }

    protected static function logTag(): string
    {
        return '[StripeWebhook]';
    }

    /**
     * Stripe always responds with JSON, even for errors.
     */
    protected static function respond(int $code, string $message): void
    {
        static::respondJson($code, ['message' => $message]);
    }

    protected static function process(): void
    {
        // The body is read raw: Stripe's signature covers the exact
        // bytes, and it is verified here, before anything is decoded.
        $payload = (string) file_get_contents('php://input');

        if ($payload === '') {
            static::respond(400, 'Empty payload');
            return;
        }

        $sigHeader = sanitize_text_field(wp_unslash((string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '')));

        if (!StripeService::verifyWebhookSignature($payload, $sigHeader)) {
            static::log('Signature verification failed');
            static::respond(400, 'Invalid signature');
            return;
        }

        // Decoded, the event is trusted for its shape only: a type and
        // an object. Each handler reads the object's fields for their
        // type before it uses them.
        $event  = json_decode($payload, true);
        $type   = is_array($event) ? ($event['type'] ?? null) : null;
        $object = is_array($event) ? ($event['data']['object'] ?? null) : null;

        if (!is_string($type) || $type === '' || !is_array($object)) {
            static::respond(400, 'Invalid event');
            return;
        }

        // An event of the other mode than the saved key's is answered
        // and set aside: a test payment is not money on a live site.
        $live = StripeService::keyIsLive();
        if ($live !== null && array_key_exists('livemode', $event) && (bool) $event['livemode'] !== $live) {
            static::respond(200, 'Event of the other mode ignored');
            return;
        }

        static::log('Received event: ' . sanitize_text_field($type));

        match ($type) {
            'checkout.session.completed'               => self::handleCheckoutCompleted($object),
            'checkout.session.async_payment_succeeded' => self::handleCheckoutCompleted($object),
            'charge.refunded'                          => self::handleChargeRefunded($object),
            default                                    => static::respond(200, 'Event ignored'),
        };
    }

    /**
     * Handle a settled checkout session - record payment, update
     * invoice, generate receipt, send notifications.
     *
     * Fires for checkout.session.completed (instant methods) and
     * checkout.session.async_payment_succeeded (delayed methods).
     * The settlement itself lives in StripeSettlement, shared with
     * the client's return trip; this maps its outcome onto the reply.
     */
    private static function handleCheckoutCompleted(array $session): void
    {
        $outcome = StripeSettlement::recordSession($session);

        static::log($outcome['message'] . ': ' . (string) ($session['id'] ?? '(no session id)'));
        static::respond($outcome['code'], $outcome['message']);
    }

    /**
     * Handle charge.refunded - match charge to payment via
     * payment_intent, create completed refund records.
     *
     * Handles both admin-initiated refunds (already processed,
     * skipped by idempotency) and Stripe-dashboard refunds.
     */
    private static function handleChargeRefunded(array $charge): void
    {
        $paymentIntentId = StripeService::id($charge['payment_intent'] ?? null, 'pi_');

        if ($paymentIntentId === '') {
            static::log('charge.refunded missing payment_intent');
            static::respond(200, 'No payment_intent, skipped');
            return;
        }

        $paymentRepo   = new PaymentRepository();
        $sourcePayment = $paymentRepo->findByStripePaymentIntent($paymentIntentId);

        if (!$sourcePayment) {
            static::log('No payment for intent: ' . $paymentIntentId);
            static::respond(200, 'Payment not found, skipped');
            return;
        }

        $invoice = Invoice::find($sourcePayment->invoice_id);

        if (!$invoice) {
            static::log('Invoice not found for payment: ' . $sourcePayment->id);
            static::respond(400, 'Invoice not found');
            return;
        }

        // Stripe left the refunds list off the charge object from API
        // version 2022-11-15 on, and an event follows the account's
        // version: when the list is missing, or runs to another page,
        // the refunds are asked for by charge id. A failed listing is
        // a 500, so Stripe retries the event.
        $refunds = $charge['refunds']['data'] ?? null;

        if (!is_array($refunds) || !empty($charge['refunds']['has_more'])) {
            $chargeId = StripeService::id($charge['id'] ?? null, 'ch_');
            $listed   = $chargeId !== ''
                ? StripeService::listRefunds($chargeId)
                : ['success' => false, 'error' => 'No charge id'];

            if (!$listed['success']) {
                static::log('Could not list refunds: ' . ($listed['error'] ?? ''));
                static::respond(500, 'Could not list refunds');
                return;
            }

            $refunds = $listed['refunds'];
        }

        $processed = 0;

        // Each refund is read field by field: an id of the right kind,
        // the status, an integer amount and a short reason.
        foreach ($refunds as $stripeRefund) {
            $refundId = is_array($stripeRefund) ? StripeService::id($stripeRefund['id'] ?? null, 're_') : '';

            if ($refundId === '') {
                continue;
            }

            // Idempotency: skip if already recorded
            if ($paymentRepo->findByStripeRefundId($refundId)) {
                continue;
            }

            $status = $stripeRefund['status'] ?? '';

            if ($status !== 'succeeded') {
                static::log('Skipping non-succeeded refund: ' . $refundId);
                continue;
            }

            $amountCents = is_numeric($stripeRefund['amount'] ?? null) ? (int) $stripeRefund['amount'] : 0;
            $amount      = StripeAmount::fromStripe($amountCents, $invoice->effectiveCurrency());

            if ($amount <= 0) {
                continue;
            }

            $reason = is_string($stripeRefund['reason'] ?? null) && $stripeRefund['reason'] !== ''
                ? mb_substr(sanitize_text_field($stripeRefund['reason']), 0, 100)
                : 'Refund processed via Stripe';

            // Skip Stripe API call since the refund already happened
            $result = InvoiceRefundService::issueRefund($invoice, [
                'amount'           => $amount,
                'reason'           => $reason,
                'use_stripe'       => false,
                'stripe_refund_id' => $refundId,
                'source'           => 'webhook',
            ]);

            if (!empty($result['already'])) {
                continue;
            }

            if ($result['success']) {
                $processed++;
                static::log('Refund recorded: ' . $refundId . ', $' . $amount);
            } else {
                static::log('Refund failed: ' . $refundId . ' - ' . ($result['message'] ?? ''));

                // The money has left the Stripe account, so a refund the
                // invoice will not take is said on the invoice, as a
                // payment it will not take is (StripeSettlement). Until
                // pass 5 of the security review it was one debug line
                // and Stripe was told the event was handled (R9 S5).
                ActivityLog::recordAdmin(
                    $invoice,
                    InvoiceActivityLog::ACTION_STRIPE_UNRECORDED,
                    'A refund of ' . FormatUtils::currency($amount, $invoice->effectiveCurrency()) . ' made in Stripe (' . $refundId . ') was not recorded: '
                        . ($result['message'] ?? 'the invoice refused it') . ' Check it in Stripe and record it on the invoice by hand.'
                );
            }

            // Re-fetch invoice for updated state before next refund
            $invoice = Invoice::find($invoice->id);
        }

        $msg = $processed > 0
            ? $processed . ' refund(s) recorded'
            : 'No new refunds to process';

        static::respond(200, $msg);
    }

}
