<?php
// src/Service/StripeSettlement.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\StripeAmount;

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
 * both fire and the money is counted once. They fire together more
 * often than not, so the look and the write are made under a lock on
 * the session (recordSession()): without it both roads looked before
 * either wrote, and one payment was recorded twice.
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

    /**
     * The claim on a session while it is recorded (recordSession()):
     * the lock's name before the session id's hash, how long a dead
     * holder is believed, and how long the second road waits for the
     * first. Recording a payment writes the receipt and queues the
     * notices, so the wait is generous; the return trip is a page
     * somebody is looking at, so it is not longer.
     */
    private const SESSION_LOCK = 'tssg_stripe_session_';

    /**
     * The key this site's session checks are made with, generated once
     * and kept, and when the site first wrote one (siteCheck()). Not the
     * WordPress salts, which a security reset rotates under a checkout
     * in flight.
     */
    private const CHECK_KEY_OPTION   = 'tssg_works_stripe_check_key';
    private const CHECK_SINCE_OPTION = 'tssg_works_stripe_check_since';
    private const LOCK_TTL     = 60;
    private const LOCK_WAIT    = 15;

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

    // -- Whose session

    /**
     * The metadata every Checkout Session this site opens carries
     * beside the invoice's id: a check made from this site's own key and
     * the invoice id. Every webhook endpoint on a Stripe account
     * receives every event of the account, each signed with its own
     * secret, so a signature says the event is Stripe's and not that the
     * session is this site's. Until pass 5 of the security review a
     * payment made on another Works site's invoice 12, on the same
     * account, was recorded on this site's invoice 12, another client's.
     *
     * @return array{site_check: string}
     */
    public static function sessionMetadata(int $invoiceId): array
    {
        add_option(self::CHECK_SINCE_OPTION, time(), '', false);

        return ['site_check' => self::siteCheck($invoiceId)];
    }

    private static function siteCheck(int $invoiceId): string
    {
        $key = (string) get_option(self::CHECK_KEY_OPTION, '');
        if ($key === '') {
            $key = bin2hex(random_bytes(32));
            if (!add_option(self::CHECK_KEY_OPTION, $key, '', false)) {
                $key = (string) get_option(self::CHECK_KEY_OPTION, $key);
            }
        }

        return substr(hash_hmac('sha256', 'stripe-session|' . $invoiceId, $key), 0, 32);
    }

    /**
     * Whether a settled session is one this site opened for the
     * invoice it names. A session with no check is one opened before
     * this site wrote checks, or another site's: it is taken only when
     * it was opened before this site's first check, and a Checkout
     * Session lives a day at most, so that window closes.
     */
    private static function isThisSitesSession(array $metadata, array $session, int $invoiceId): bool
    {
        $check = is_scalar($metadata['site_check'] ?? null) ? (string) $metadata['site_check'] : '';
        if ($check !== '') {
            return hash_equals(self::siteCheck($invoiceId), $check);
        }

        $since   = (int) get_option(self::CHECK_SINCE_OPTION, 0);
        $created = is_numeric($session['created'] ?? null) ? (int) $session['created'] : 0;

        return $since === 0 || ($created > 0 && $created < $since);
    }

    // -- Shared settlement

    /**
     * The invoice a payment for $invoice belongs on: $invoice itself, or,
     * for one superseded by a merge, the invoice it was consolidated
     * into, followed for at most ten hops. A superseded invoice with no
     * forward link comes back as it is.
     */
    public static function liveInvoice(Invoice $invoice): Invoice
    {
        $current = $invoice;

        for ($hop = 0; $hop < 10 && $current->status === Invoice::STATUS_SUPERSEDED; $hop++) {
            $next = (int) ($current->consolidated_into_id ?? 0) > 0 ? Invoice::find((int) $current->consolidated_into_id) : null;
            if (!$next instanceof Invoice) {
                break;
            }
            $current = $next;
        }

        return $current;
    }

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

        // A session another integration or another site opened is
        // answered 200, so Stripe does not retry it for days, and left
        // alone.
        if (!$invoiceId || !self::isThisSitesSession($metadata, $session, $invoiceId)) {
            return self::outcome(true, false, 200, 'Not a session this site opened');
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

        $named = Invoice::find($invoiceId);

        if (!$named) {
            return self::outcome(false, false, 400, 'Invoice not found');
        }

        $amountCents = is_numeric($session['amount_total'] ?? null) ? (int) $session['amount_total'] : 0;
        $amount      = StripeAmount::fromStripe($amountCents, $named->effectiveCurrency());

        if ($amount <= 0) {
            return self::outcome(false, false, 400, 'Missing amount_total');
        }

        // A session settled in another currency than the invoice's is
        // not booked as the invoice's: its figure would be read in the
        // wrong units (a payer's local currency, where the account
        // offers one). The owner records it by hand from Stripe.
        $paidIn = is_string($session['currency'] ?? null) ? strtoupper(sanitize_key($session['currency'])) : '';
        if ($paidIn !== '' && $paidIn !== strtoupper($named->effectiveCurrency())) {
            ActivityLog::recordAdmin(
                $named,
                InvoiceActivityLog::ACTION_STRIPE_UNRECORDED,
                'A Stripe payment (session ' . $sessionId . ') was taken in ' . $paidIn . ', not this invoice\'s ' . strtoupper($named->effectiveCurrency())
                    . ', and was not recorded. Check the amount in Stripe and record it on the invoice by hand.'
            );

            return self::outcome(true, false, 200, 'Paid in ' . $paidIn . '; payment not recorded');
        }

        // A checkout opened before a merge pays the invoice the original
        // was consolidated into; a cancelled one has nowhere to go and
        // is logged for the owner, answered 200 so Stripe stops retrying.
        $invoice = self::liveInvoice($named);

        if (in_array($invoice->status, [Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true)) {
            ActivityLog::recordAdmin(
                $named,
                InvoiceActivityLog::ACTION_STRIPE_UNRECORDED,
                'Stripe payment of ' . FormatUtils::currency($amount, $named->effectiveCurrency()) . ' (session ' . $sessionId . ') arrived after this invoice was '
                    . strtolower($invoice->statusLabel()) . ' and was not recorded. Refund it in Stripe or record it on the invoice that replaced this one.'
            );

            return self::outcome(true, false, 200, 'Invoice is ' . $invoice->status . '; payment not recorded');
        }

        $recordedBy = self::facilitator($metadata);

        // Expanded or not, the intent id is what the refund path keys on.
        $intent   = $session['payment_intent'] ?? null;
        $intentId = StripeService::id(is_array($intent) ? ($intent['id'] ?? null) : $intent, 'pi_');

        // Asked of Stripe before the claim below, so the lock is never
        // held across a call out.
        $detail = $intentId !== '' ? self::paymentDetail($session) : null;

        // The claim. "Is it on file" and "write it" are two steps, and
        // Stripe sends the webhook as it sends the payer back, so both
        // roads reach here together and each passed the first step
        // before either took the second: one payment, two rows, the
        // invoice credited twice. The lock makes the two steps one. The
        // road that arrives second waits for the first to finish and
        // then finds the payment on file; one that cannot get the lock
        // in time records nothing and answers 503, which Stripe retries.
        $lock = self::SESSION_LOCK . md5($sessionId);

        if (!Lock::acquire($lock, self::LOCK_TTL, self::LOCK_WAIT)) {
            return self::outcome(false, false, 503, 'Another request is recording this session');
        }

        try {
            if ((new PaymentRepository())->findByStripeSessionId($sessionId)) {
                return self::outcome(true, false, 200, 'Already processed');
            }

            // The invoice as it stands now: the wait may have been on
            // another payment of this same invoice.
            $invoice = Invoice::find((int) $invoice->id) ?? $invoice;

            $result = InvoiceService::recordPayment($invoice, [
                'amount'                => $amount,
                'method'                => Payment::METHOD_STRIPE,
                'stripe_session_id'     => $sessionId,
                'stripe_payment_intent' => $intentId !== '' ? $intentId : null,
                'paid_at'               => current_time('mysql'),
                'recorded_by'           => $recordedBy,
                'method_detail'         => $detail,
                'allow_beyond_balance'  => true,
            ]);
        } finally {
            Lock::release($lock);
        }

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
