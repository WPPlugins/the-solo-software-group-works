<?php
// src/Handlers/StripeCheckoutHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Crm\Service\StripeService;
use TSSG\Works\Crm\Service\StripeSettlement;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractPublicAjaxHandler;
use TSSG\Works\Handlers\VerifiesPublicToken;
use TSSG\Works\Utils\StripeAmount;

/**
 * AJAX handler for creating Stripe Checkout sessions.
 *
 * Two callers, one session flow:
 *
 *   Public  the invoice page "Pay Invoice" button. Clients are
 *           unauthenticated, so the request authenticates with the
 *           invoice public_token, with the page nonce every public
 *           call carries riding along. Success and cancel return
 *           to the public invoice page.
 *
 *   Admin   the edit page "Accept Card Payment" button, for taking
 *           a card in person. No public_token in the request; auth
 *           is the tssg_stripe_create_session nonce plus the core
 *           capability. Success and cancel return to the edit page.
 *           The operator rides in the session metadata as
 *           recorded_by, so the payment the webhook or the return
 *           trip records is logged as theirs, not the client's.
 *
 * The admin checks run before the invoice is looked up, so a
 * request carrying neither credential is refused before it can
 * learn whether an invoice id exists.
 *
 * Registered as both wp_ajax and wp_ajax_nopriv for the public
 * path. Either way the webhook records the payment when Stripe
 * confirms it.
 */
final class StripeCheckoutHandler extends AbstractPublicAjaxHandler
{
    use VerifiesPublicToken;

    protected static function actions(): array
    {
        return ['tssg_stripe_create_session' => 'handle'];
    }

    public static function handle(): void
    {
        // Two callers, two complete paths. A client on the public
        // invoice page sends the invoice's public_token, which has to
        // match the invoice it names; an operator sends none and
        // carries the tssg_stripe_create_session nonce and the core
        // capability instead, checked before the invoice is looked up
        // so a caller holding neither credential learns nothing about
        // which ids exist.
        $publicToken = self::publicToken();
        $isAdmin     = $publicToken === '';

        if ($isAdmin) {
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), 'tssg_stripe_create_session')) {
                wp_send_json_error([
                    'message' => 'Authentication failed. Refresh the page and try again.',
                ]);
            }

            if (!current_user_can(Access::CAP_CORE) || !self::staffHoldsApp()) {
                wp_send_json_error([
                    'message' => 'You do not have permission to do that.',
                ], 403);
            }
        }

        $invoiceId = self::optionalInt('invoice_id');
        $rawAmount = self::optionalString('amount');

        if (!$invoiceId) {
            wp_send_json_error([
                'message' => 'Invalid request.',
            ]);
        }

        $invoice = Invoice::find($invoiceId);

        if ($isAdmin) {
            if (!$invoice) {
                wp_send_json_error([
                    'message' => 'Invoice not found.',
                ]);
            }
        } else {
            // A missing invoice and a wrong token answer alike, so the
            // public path is not an id oracle either.
            $invoice = self::requireTokenMatch($invoice, $publicToken, 'Invoice not found.');
        }

        if (!$invoice->canRecordPayment()) {
            wp_send_json_error([
                'message' => 'This invoice cannot accept payments.',
            ]);
        }

        if (!StripeService::isConfigured()) {
            wp_send_json_error([
                'message' => 'Online payments are not configured. Please contact us.',
            ]);
        }

        $amount = FormatUtils::parseAmount($rawAmount);

        if ($amount === null || $amount <= 0) {
            wp_send_json_error([
                'message' => 'Please enter a valid payment amount.',
            ]);
        }

        $balanceDue = (float) ($invoice->balance_due ?? 0);

        if ($amount > $balanceDue + 0.01) {
            wp_send_json_error([
                'message' => 'Amount exceeds the balance due.',
            ]);
        }

        // In Stripe's own unit for the currency, which is not always
        // a hundredth (StripeAmount).
        $currency    = $invoice->effectiveCurrency();
        $amountCents = StripeAmount::toStripe($amount, $currency);

        // Success and cancel land back where the payment started. The
        // success URL carries the session id so the landing page can
        // settle the payment itself (StripeSettlement) without waiting
        // on the webhook. Appended raw: Stripe substitutes the literal
        // braces and leaves an encoded placeholder alone.
        //
        // The parameter name must not contain "session". The OWASP
        // Core Rule Set that shared hosts run (Bluehost among them)
        // has session-fixation rules that block any request carrying
        // a parameter named session_id, sessionid, phpsessid, and the
        // like when it arrives from another site with no referer,
        // which a redirect from checkout.stripe.com always does.
        $returnUrl  = $isAdmin ? $invoice->adminEditUrl() : $invoice->publicUrl();
        $successUrl = add_query_arg('tssg_payment', 'success', $returnUrl)
            . '&' . StripeSettlement::RETURN_PARAM . '={CHECKOUT_SESSION_ID}';
        $cancelUrl  = add_query_arg('tssg_payment', 'cancelled', $returnUrl);

        // Prefill the payer email from the invoice recipient.
        $client    = InvoiceService::resolveClient($invoice->client_id);
        $recipient = InvoiceService::resolveRecipient($invoice, $client);
        $email     = $recipient ? NotificationService::resolveEmail($recipient) : null;

        $metadata = [
            'invoice_id'       => $invoice->id,
            'client_id'        => $invoice->client_id ?? '',
            'reference_number' => $invoice->reference_number ?? '',
        ] + StripeSettlement::sessionMetadata((int) $invoice->id);

        // A card taken in person is the operator's payment to account
        // for, not the client's own; settlement reads it back from
        // Stripe's copy of the session.
        if ($isAdmin) {
            $metadata['recorded_by'] = get_current_user_id();
        }

        $result = StripeService::createCheckoutSession(
            $amountCents,
            $currency,
            $successUrl,
            $cancelUrl,
            $metadata,
            $email
        );

        if (!$result['success']) {
            wp_send_json_error([
                'message' => $result['error'] ?? 'Failed to create payment session.',
            ]);
        }

        wp_send_json_success([
            'url'        => $result['url'],
            'session_id' => $result['session_id'],
        ]);
    }
}
