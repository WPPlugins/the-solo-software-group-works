<?php
// src/Service/StripeService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\Log;

/**
 * Stripe REST API wrapper.
 *
 * No SDK. Uses wp_remote_post()/wp_remote_get() with
 * basic auth, same pattern as MmsService for Twilio.
 *
 * Handles:
 *   - Checkout Session creation (payment collection)
 *   - Session retrieval (success page data)
 *   - Refund creation (Phase 6)
 *   - Webhook signature verification
 *
 * All amounts are in the smallest currency unit (cents
 * for USD). Conversion happens at the call site.
 */
class StripeService
{
    private const API_BASE = 'https://api.stripe.com/v1';

    // -- Configuration

    /**
     * Check if Stripe keys are configured.
     */
    public static function isConfigured(): bool
    {
        return !empty(self::secretKey())
            && !empty(self::publishableKey());
    }

    public static function publishableKey(): string
    {
        return Settings::string(SettingKeys::STRIPE_PUBLISHABLE_KEY, '');
    }

    private static function secretKey(): string
    {
        return Settings::string(SettingKeys::STRIPE_SECRET_KEY, '');
    }

    private static function webhookSecret(): string
    {
        return Settings::string(SettingKeys::STRIPE_WEBHOOK_SECRET, '');
    }

    // -- Checkout Sessions

    /**
     * Create a Stripe Checkout Session for invoice payment.
     *
     * @param int    $amountCents  Amount in cents
     * @param string $currency     Three-letter currency code
     * @param string $successUrl   Redirect after payment
     * @param string $cancelUrl    Redirect on cancel
     * @param array  $metadata     Stored on the session (invoice_id, client_id, etc.)
     * @return array{success: bool, url?: string, session_id?: string, error?: string}
     */
    public static function createCheckoutSession(
        int     $amountCents,
        string  $currency,
        string  $successUrl,
        string  $cancelUrl,
        array   $metadata = [],
        ?string $customerEmail = null
    ): array {
        // No payment_method_types: Stripe Checkout resolves the methods
        // dynamically from the account's dashboard configuration (card is
        // always on; crypto, Cash App, and others appear when enabled
        // there).
        $params = [
            'mode'                         => 'payment',
            'line_items[0][price_data][currency]'    => strtolower($currency),
            'line_items[0][price_data][unit_amount]'  => $amountCents,
            'line_items[0][price_data][product_data][name]' =>
                $metadata['reference_number'] ?? 'Invoice Payment',
            'line_items[0][quantity]'       => 1,
            'success_url'                  => $successUrl,
            'cancel_url'                   => $cancelUrl,
        ];

        // Prefills and locks the email field on the Checkout page.
        if ($customerEmail !== null && $customerEmail !== '') {
            $params['customer_email'] = $customerEmail;
        }

        // Flatten metadata into Stripe's format
        foreach ($metadata as $key => $value) {
            $params["metadata[{$key}]"] = (string) $value;
        }

        $response = self::post('/checkout/sessions', $params);

        if (!$response['success']) {
            return $response;
        }

        $data = $response['data'];

        return [
            'success'    => true,
            'url'        => $data['url'] ?? '',
            'session_id' => $data['id'] ?? '',
        ];
    }

    /**
     * Retrieve a Checkout Session by ID.
     *
     * Used after webhook to get payment details (card brand,
     * last4, payment intent).
     *
     * @return array{success: bool, data?: array, error?: string}
     */
    public static function retrieveSession(string $sessionId): array
    {
        if (self::id($sessionId, 'cs_') === '') {
            return ['success' => false, 'error' => 'Not a Checkout Session id.'];
        }

        return self::get('/checkout/sessions/' . rawurlencode($sessionId) . '?expand[]=payment_intent.latest_charge');
    }

    // -- Refunds (Phase 6 prep)

    /**
     * Create a refund for a payment intent.
     *
     * @param string $paymentIntentId Stripe payment intent ID
     * @param int    $amountCents     Refund amount in cents
     * @return array{success: bool, refund_id?: string, error?: string}
     */
    public static function createRefund(
        string $paymentIntentId,
        int    $amountCents
    ): array {
        $response = self::post('/refunds', [
            'payment_intent' => $paymentIntentId,
            'amount'         => $amountCents,
        ]);

        if (!$response['success']) {
            return $response;
        }

        return [
            'success'   => true,
            'refund_id' => $response['data']['id'] ?? '',
        ];
    }

    /**
     * The refunds on a charge, for a charge.refunded event that does
     * not carry them: since API version 2022-11-15 Stripe leaves the
     * refunds list off the charge object unless it is expanded, and
     * an event follows the account's version.
     *
     * @return array{success: bool, refunds?: array<int, mixed>, error?: string}
     */
    public static function listRefunds(string $chargeId): array
    {
        if (self::id($chargeId, 'ch_') === '') {
            return ['success' => false, 'error' => 'Not a charge id.'];
        }

        $response = self::get('/refunds?charge=' . rawurlencode($chargeId) . '&limit=100');

        if (!$response['success']) {
            return $response;
        }

        $refunds = $response['data']['data'] ?? [];

        return ['success' => true, 'refunds' => is_array($refunds) ? $refunds : []];
    }

    // -- Webhook Signature Verification

    /**
     * Verify a Stripe webhook signature.
     *
     * Compares the HMAC-SHA256 of the raw body against
     * the v1 signature in the Stripe-Signature header.
     *
     * @param string $payload   Raw POST body
     * @param string $sigHeader Stripe-Signature header value
     * @param int    $tolerance Max age in seconds (default 300)
     * @return bool
     */
    public static function verifyWebhookSignature(
        string $payload,
        string $sigHeader,
        int    $tolerance = 300
    ): bool {
        $secret = self::webhookSecret();

        if (empty($secret) || empty($sigHeader)) {
            return false;
        }

        // Parse the signature header
        $parts = [];
        foreach (explode(',', $sigHeader) as $item) {
            $pair = explode('=', $item, 2);
            if (count($pair) === 2) {
                $parts[trim($pair[0])] = trim($pair[1]);
            }
        }

        $timestamp = $parts['t']  ?? '';
        $signature = $parts['v1'] ?? '';

        if (empty($timestamp) || empty($signature)) {
            return false;
        }

        // Check timestamp tolerance
        if (abs(time() - (int) $timestamp) > $tolerance) {
            Log::debug('[StripeService] Webhook timestamp outside tolerance');
            return false;
        }

        // Compute expected signature
        $signedPayload = $timestamp . '.' . $payload;
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * A Stripe object id of the expected kind, or ''. Stripe ids are
     * a prefix, an underscore and letters and digits (cs_, pi_, re_,
     * ch_); anything else, or anything but a string, is refused
     * before it reaches a lookup or an API path.
     */
    public static function id(mixed $value, string $prefix): string
    {
        if (!is_string($value) || strlen($value) > 255) {
            return '';
        }

        return preg_match('/^' . preg_quote($prefix, '/') . '[A-Za-z0-9_]+$/D', $value) === 1 ? $value : '';
    }

    // -- HTTP helpers

    /**
     * POST to Stripe API.
     *
     * @return array{success: bool, data?: array, error?: string}
     */
    private static function post(string $endpoint, array $params): array
    {
        $url = self::API_BASE . $endpoint;
        $key = self::secretKey();

        if (empty($key)) {
            return [
                'success' => false,
                'error'   => 'Stripe secret key not configured.',
            ];
        }

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($key . ':'),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => $params,
            'timeout' => 30,
        ]);

        return self::parseResponse($response);
    }

    /**
     * GET from Stripe API.
     *
     * @return array{success: bool, data?: array, error?: string}
     */
    private static function get(string $endpoint): array
    {
        $url = self::API_BASE . $endpoint;
        $key = self::secretKey();

        if (empty($key)) {
            return [
                'success' => false,
                'error'   => 'Stripe secret key not configured.',
            ];
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($key . ':'),
            ],
            'timeout' => 30,
        ]);

        return self::parseResponse($response);
    }

    /**
     * Parse a wp_remote response into a standard result.
     */
    private static function parseResponse($response): array
    {
        if (is_wp_error($response)) {
            $msg = $response->get_error_message();
            Log::debug('[StripeService] WP error: ' . $msg);
            return ['success' => false, 'error' => $msg];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code < 200 || $code >= 300) {
            $error = $data['error']['message']
                ?? "Stripe API returned HTTP {$code}";
            Log::debug('[StripeService] API error: ' . $error);
            return ['success' => false, 'error' => $error];
        }

        return ['success' => true, 'data' => $data ?? []];
    }
}
