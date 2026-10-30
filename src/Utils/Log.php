<?php
// src/Utils/Log.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Diagnostic logging that is silent on a normal install.
 *
 * Every log call in the plugin routes through here. Nothing is
 * written unless WP_DEBUG is on, so a customer's wp-content never
 * accumulates a debug.log this plugin filled, and Plugin Check
 * has no bare error_log() to flag.
 *
 * Two levels:
 *
 *   debug()  something went wrong and the operator or a
 *            developer would want to know. WP_DEBUG only.
 *   trace()  per-request chatter, one or more lines on every
 *            dispatch. WP_DEBUG plus TSSG_WORKS_TRACE, because
 *            leaving it on WP_DEBUG alone drowns the real
 *            entries on a busy screen.
 *
 * WP_DEBUG_LOG is honoured when the host sets it to false
 * explicitly, so a site running WP_DEBUG with display-only
 * output does not get a file written behind its back.
 *
 * redact() is the backstop, not the control. The control is that
 * no call site passes a credential; the one that did, the nonce
 * value on dispatch failure, was removed. Since a future call
 * site could reintroduce one, a value written after a
 * credential-shaped label is masked on the way out.
 *
 * Matching on the label rather than on the value's shape is
 * deliberate. A length or alphabet rule cannot tell a 16
 * character token from a 16 character class name, and mangling
 * "AbstractRepository" would cost more than the rule buys.
 */
final class Log
{
    /** Labels whose value is never written to a log. */
    private const SECRET_LABELS = [
        'nonce', 'token', 'secret', 'key', 'password',
        'signature', 'authorization', 'apikey', 'api_key',
    ];

    /**
     * Write a diagnostic line. No-op unless WP_DEBUG.
     */
    public static function debug(string $message): void
    {
        if (!self::enabled()) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated by WP_DEBUG in enabled() and redacted
        error_log(self::redact($message));
    }

    /**
     * Write a high-volume line. Additionally requires
     * TSSG_WORKS_TRACE, so per-dispatch logging is opt-in.
     */
    public static function trace(string $message): void
    {
        if (!defined('TSSG_WORKS_TRACE') || !TSSG_WORKS_TRACE) {
            return;
        }

        self::debug($message);
    }

    /**
     * Whether anything should be written at all.
     */
    public static function enabled(): bool
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return false;
        }

        if (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG === false) {
            return false;
        }

        return true;
    }

    /**
     * Mask the value written after a credential-shaped label, so
     * "token=aB3xY9zQ" becomes "token=[redacted]". The label
     * survives, which is what makes the line useful.
     */
    private static function redact(string $message): string
    {
        $labels = implode('|', self::SECRET_LABELS);

        return (string) preg_replace(
            '/\b(' . $labels . ')(\s*[=:]\s*)\S+/i',
            '$1$2[redacted]',
            $message
        );
    }
}
