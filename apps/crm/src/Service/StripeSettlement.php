<?php
// src/Service/StripeSettlement.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;

/**
 * Turns a paid Stripe Checkout Session into a recorded payment.
 *
 * Two roads lead here and both end in recordSession(): the webhook
 * (Stripe pushes the session to ?tssg_stripe_webhook=1) and the
 * return trip (the client lands back on the invoice with the session
 * id in the URL and the plugin pulls the session from Stripe). Stripe
 * documents running the same idempotent fulfilment from both, because
 * either can arrive first or not at all: a client closes the tab
 * before returning, or the site owner never set the webhook up.
 *
 * Nothing in a URL is believed. The session id is a lookup key; the
 * decision rests on Stripe's answer, fetched with the secret key:
 * payment_status must be paid, the recorded amount is Stripe's
 * amount_total (a partial payment records as partial), the session's
 * metadata must name the invoice being viewed, and a session already
 * on file is skipped by id, so the webhook and the return trip can
 * both fire and the money is counted once.
 *
 * The metadata may also name the staff member who took the payment
 * in person (recorded_by: Accept Card Payment, or a card taken in the
 * field) and the visit it was taken on (visit_id). Both are read from
 * Stripe's answer, never the URL, and a field payment leaves its line
 * on the visit's service once it is recorded (CALENDAR.md Part 11).
 */
final class StripeSettlement
{
    /**
     * Query parameter that carries the Checkout Session id on the
     * return trip. Deliberately not "session_id": the OWASP Core Rule
     * Set on shared hosts blocks a parameter by that name (and any
     * other containing "session") when the request arrives from
     * another site with no referer, which the redirect from
     * checkout.stripe.com is. See StripeCheckoutHandler.
     */
    public const RETURN_PARAM = 'tssg_checkout';

    /** Per-request memo, keyed by session id, so a page that loads
     *  the invoice twice asks Stripe once. */
    private static array $reconciled = [];

    // -- Return trip

    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- return leg from Stripe Checkout; the URL is a lookup key and the settlement is decided by Stripe's answer

    /** Whether this request is a return from Checkout carrying a session. */
    public static function returnRequested(): bool
    {
        return isset($_GET['tssg_payment'], $_GET[self::RETURN_PARAM])
            && $_GET['tssg_payment'] === 'success';
    }

    public static function returnSessionId(): string
    {
        return StripeService::id(sanitize_text_field(wp_unslash($_GET[self::RETURN_PARAM] ?? '')), 'cs_');
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

    /**
     * Settle the session named on a return trip against the invoice
     * the visitor is looking at. True when a payment was recorded on
     * this call; false for anything else, and the page still renders.
     */
    public static function reconcileReturn(Invoice $invoice, string $sessionId): bool
    {
        if (StripeService::id($sessionId, 'cs_') === '') {
            return false;
        }

        if (array_key_exists($sessionId, self::$reconciled)) {
            return self::$reconciled[$sessionId];
        }

        if (!StripeService::isConfigured()) {
            return self::$reconciled[$sessionId] = false;
        }

        // Already on file (the webhook won the race): no call to make.
        if ((new PaymentRepository())->findByStripeSessionId($sessionId)) {
            return self::$reconciled[$sessionId] = false;
        }

        $result = StripeService::retrieveSession($sessionId);

        if (!$result['success']) {
            Log::debug('[StripeSettlement] Session lookup failed: ' . ($result['error'] ?? ''));
            return self::$reconciled[$sessionId] = false;
        }

        $session = $result['data'] ?? [];

        // The URL could name any session on the account. Only the one
        // Checkout created for this very invoice may settle it.
        if ((int) ($session['metadata']['invoice_id'] ?? 0) !== (int) $invoice->id) {
            Log::debug('[StripeSettlement] Session is not for invoice ' . (int) $invoice->id);
            return self::$reconciled[$sessionId] = false;
        }

        $outcome = self::recordSession($session);

        if (!$outcome['success']) {
            Log::debug('[StripeSettlement] ' . $outcome['message']);
        }

        return self::$reconciled[$sessionId] = $outcome['recorded'];
    }

    // -- Shared settlement

    /**
     * Record the payment a Checkout Session represents, once.
     *
     * Accepts the session as Stripe sends it in a webhook (ids as
     * strings) or as retrieveSession() returns it (payment_intent
     * expanded with its latest charge). The code and message map
     * straight onto the webhook's HTTP reply.
     *
     * @return array{success: bool, recorded: bool, code: int, message: string}
     */
    public static function recordSession(array $session): array
    {
        // Every field is read for its type: Stripe ids by prefix and
        // character set, numbers as numbers, the status as the one word
        // that means paid. The session comes from a verified webhook or
        // from Stripe's own answer, never from the URL.
        $sessionId = StripeService::id($session['id'] ?? null, 'cs_');

        if ($sessionId === '') {
            return self::outcome(false, false, 400, 'Missing session ID');
        }

        $metadata  = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $invoiceId = is_scalar($metadata['invoice_id'] ?? null) ? absint($metadata['invoice_id']) : 0;

        if (!$invoiceId) {
            return self::outcome(false, false, 400, 'Missing invoice_id in metadata');
        }

        // Settlement gate: a delayed payment method completes checkout
        // with payment_status unpaid and settles later through the
        // async webhook event. Only record once the money is confirmed,
        // which is the word paid and nothing else; a session that does
        // not say is not recorded either.
        $paymentStatus = is_string($session['payment_status'] ?? null) ? $session['payment_status'] : '';

        if ($paymentStatus !== 'paid') {
            return self::outcome(true, false, 200, 'Awaiting settlement (' . ($paymentStatus === '' ? 'no payment_status' : sanitize_text_field($paymentStatus)) . ')');
        }

        if ((new PaymentRepository())->findByStripeSessionId($sessionId)) {
            return self::outcome(true, false, 200, 'Already processed');
        }

        $invoice = Invoice::find($invoiceId);

        if (!$invoice) {
            return self::outcome(false, false, 400, 'Invoice not found');
        }

        $amountCents = is_numeric($session['amount_total'] ?? null) ? (int) $session['amount_total'] : 0;
        $amount      = round($amountCents / 100, 2);

        if ($amount <= 0) {
            return self::outcome(false, false, 400, 'Missing amount_total');
        }

        $recordedBy = self::facilitator($metadata);

        // Expanded or not, the intent id is what the refund path keys on.
        $intent   = $session['payment_intent'] ?? null;
        $intentId = StripeService::id(is_array($intent) ? ($intent['id'] ?? null) : $intent, 'pi_');

        $result = InvoiceService::recordPayment($invoice, [
            'amount'                => $amount,
            'method'                => Payment::METHOD_STRIPE,
            'stripe_session_id'     => $sessionId,
            'stripe_payment_intent' => $intentId !== '' ? $intentId : null,
            'paid_at'               => current_time('mysql'),
            'recorded_by'           => $recordedBy,
            'method_detail'         => $intentId !== '' ? self::paymentDetail($session) : null,
        ]);

        if (!$result['success']) {
            return self::outcome(false, false, 500, 'Payment recording failed: ' . ($result['message'] ?? ''));
        }

        // Only a payment recorded on this call gets its field line; the
        // already-processed and unsettled paths returned above, so a
        // webhook and a return trip for one session write it once.
        if ($recordedBy !== null) {
            $paymentId = (int) ($result['payment_id'] ?? 0);
            self::logFieldCollection($metadata, $invoice, $amount, $recordedBy, $paymentId);
        }

        return self::outcome(true, true, 200, 'Payment recorded');
    }

    /**
     * The staff member who took the payment in person, from the
     * session's metadata. Only someone who still holds a field role
     * or better is believed; anyone else, or no one, means the client
     * paid for themselves.
     */
    private static function facilitator(array $metadata): ?int
    {
        $userId = is_scalar($metadata['recorded_by'] ?? null) ? absint($metadata['recorded_by']) : 0;

        return Access::isFieldUser($userId) ? $userId : null;
    }

    /**
     * Write the field line for a card taken on a visit: "Collected
     * $120.00 by card in the field on visit #45 by Alex". A session
     * with no visit (Accept Card Payment) or a visit since removed
     * leaves only the invoice's own activity.
     */
    private static function logFieldCollection(
        array $metadata,
        Invoice $invoice,
        float $amount,
        int $userId,
        int $paymentId
    ): void {
        $visitId = is_scalar($metadata['visit_id'] ?? null) ? absint($metadata['visit_id']) : 0;

        if ($visitId <= 0) {
            return;
        }

        $visit = ServiceVisit::find($visitId);

        if (!$visit) {
            return;
        }

        JobActivityLog::recordField(
            $visit,
            'Collected ' . FormatUtils::currency($amount, $invoice->effectiveCurrency()) . ' by card',
            $userId,
            [
                'invoice_id' => (int) $invoice->id,
                'payment_id' => $paymentId,
            ]
        );
    }

    /**
     * Human label for how the session was paid: "Visa ending in
     * 4242", or the method's type name for anything that is not a
     * card. Reads the expanded charge when the session carries one
     * and fetches it otherwise (a webhook payload carries only ids).
     * Null when nothing can be learned.
     */
    private static function paymentDetail(array $session): ?string
    {
        $charge = $session['payment_intent']['latest_charge'] ?? null;

        if (!is_array($charge)) {
            $fetched = StripeService::retrieveSession((string) ($session['id'] ?? ''));
            $charge  = $fetched['success']
                ? ($fetched['data']['payment_intent']['latest_charge'] ?? null)
                : null;
        }

        if (!is_array($charge)) {
            return null;
        }

        $methodDetails = is_array($charge['payment_method_details'] ?? null) ? $charge['payment_method_details'] : [];
        $card          = $methodDetails['card'] ?? null;

        if (is_array($card)) {
            $brand = is_string($card['brand'] ?? null) && $card['brand'] !== ''
                ? ucfirst(sanitize_text_field($card['brand']))
                : 'Card';
            $last4 = preg_match('/^\d{4}$/', (string) ($card['last4'] ?? '')) === 1
                ? (string) $card['last4']
                : '****';

            return $brand . ' ending in ' . $last4;
        }

        $type = is_string($methodDetails['type'] ?? null) ? sanitize_text_field($methodDetails['type']) : '';

        if ($type === '') {
            return null;
        }

        return match ($type) {
            'cashapp' => 'Cash App Pay',
            'link'    => 'Link',
            'crypto'  => 'Crypto',
            default   => ucwords(str_replace('_', ' ', $type)),
        };
    }

    /** @return array{success: bool, recorded: bool, code: int, message: string} */
    private static function outcome(bool $success, bool $recorded, int $code, string $message): array
    {
        return [
            'success'  => $success,
            'recorded' => $recorded,
            'code'     => $code,
            'message'  => $message,
        ];
    }
}
