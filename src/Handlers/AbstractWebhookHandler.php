<?php
// src/Handlers/AbstractWebhookHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Utils\Log;

/**
 * Base class for webhook endpoints.
 *
 * Provides the register/intercept envelope, response helpers,
 * HMAC verification utility, and tagged logging. Hooks in early
 * enough to intercept before WordPress routing.
 *
 * When it hooks is overridable, because "as early as possible"
 * and "late enough for the services I depend on" are different
 * answers. A handler that only reads its own request wants the
 * former; one that drives another subsystem needs the latter, and
 * getting that wrong makes the subsystem report itself unavailable
 * rather than failing loudly.
 *
 * Subclasses implement queryParam() and process().
 */
abstract class AbstractWebhookHandler
{
    /**
     * GET parameter that identifies this webhook.
     * e.g. 'tssg_stripe_webhook'
     */
    abstract protected static function queryParam(): string;

    /**
     * Handle the verified POST request.
     */
    abstract protected static function process(): void;

    /**
     * Log tag prefix for error_log entries.
     * Default: [ClassName]
     */
    protected static function logTag(): string
    {
        $parts = explode('\\', static::class);
        return '[' . end($parts) . ']';
    }

    // -- Lifecycle

    final public static function register(): void
    {
        add_action(static::hookName(), [static::class, 'intercept'], static::hookPriority());
    }

    /**
     * Hook the interception runs on. Default is the earliest
     * point that still has a loaded WordPress.
     */
    protected static function hookName(): string
    {
        return 'init';
    }

    protected static function hookPriority(): int
    {
        return 1;
    }

    public static function intercept(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- query-var route switch; the webhook body is signature-verified before anything runs
        if (!isset($_GET[static::queryParam()])) {
            return;
        }

        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            static::respond(405, 'Method not allowed');
            return;
        }

        static::process();
    }

    // -- Response helpers

    /**
     * Plain text response and exit.
     */
    protected static function respond(int $code, string $message): void
    {
        status_header($code);
        header('Content-Type: text/plain; charset=utf-8');
        // Plain-text reply to the webhook sender; the message is a
        // fixed string from the handler, never request input.
        static::emit($message);
        exit;
    }

    /**
     * Write a reply body to the output stream. Webhook replies are
     * machine-read text, JSON or XML, not HTML printed into a page.
     */
    protected static function emit(string $body): void
    {
        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fwrite($out, $body); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output is the response body, not a file
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the output stream, not a file
        }
    }

    /**
     * JSON response and exit.
     */
    protected static function respondJson(int $code, array $data): void
    {
        status_header($code);
        header('Content-Type: application/json');
        echo wp_json_encode($data);
        exit;
    }

    /**
     * XML response and exit.
     * Typical use: empty TwiML for Twilio webhooks.
     */
    protected static function respondXml(string $xml, int $code = 200): void
    {
        status_header($code);
        header('Content-Type: application/xml; charset=utf-8');
        // TwiML built by the handler from escaped values.
        static::emit($xml);
        exit;
    }

    // -- Utilities

    /**
     * Compare an HMAC signature against an expected value.
     *
     * @param string $data     Signed data
     * @param string $secret   Signing key
     * @param string $expected Expected signature (base64)
     * @param string $algo     Hash algorithm (default: sha256)
     */
    protected static function verifyHmac(
        string $data,
        string $secret,
        string $expected,
        string $algo = 'sha256'
    ): bool {
        if ($secret === '' || $expected === '') {
            return false;
        }

        $computed = base64_encode(
            hash_hmac($algo, $data, $secret, true)
        );

        return hash_equals($computed, $expected);
    }

    /**
     * Best-effort client IP for audit trails.
     */
    protected static function clientIp(): ?string
    {
        return ClientIp::get();
    }

    /**
     * Tagged error_log entry.
     */
    protected static function log(string $message): void
    {
        Log::debug(static::logTag() . ' ' . $message);
    }
}
