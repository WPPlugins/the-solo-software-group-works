<?php
// src/Notifications/SentNotifierLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Notifications;

defined('ABSPATH') || exit;

/**
 * Request-scoped record of which notifiers fired during this request.
 *
 * Automatic sends happen deep inside the save sequence, several
 * frames below the AJAX handler that has to report them: the welcome
 * and the SMS opt-in request both fire from a model promotion hook
 * that returns void. Rather than thread a return value back up
 * through every layer, the triggers record what they sent and the
 * handler reads it once on the way out.
 *
 * Inferring the send from record state instead would be wrong. Every
 * one of these notifiers has gates (no address, notifier disabled,
 * MMS unconfigured, import context) that can suppress it after the
 * state change that appears to imply it.
 *
 * Scope is one PHP request. Nothing persists.
 */
final class SentNotifierLog
{
    public const WELCOME      = 'welcome';
    public const EMAIL_VERIFY = 'email_verify';
    public const SMS_OPTIN    = 'sms_optin';
    public const MARKETING    = 'marketing_optin';

    /** Human labels for the client-facing confirmation. */
    private const LABELS = [
        self::WELCOME      => 'Welcome email sent.',
        self::EMAIL_VERIFY => 'Verification email sent.',
        self::SMS_OPTIN    => 'Opt-in request sent.',
        self::MARKETING    => 'Marketing opt-in request sent.',
    ];

    /** @var string[] */
    private static array $sent = [];

    /** Called by a trigger or service once a send has actually gone out. */
    public static function record(string $notifier): void
    {
        if (!in_array($notifier, self::$sent, true)) {
            self::$sent[] = $notifier;
        }
    }

    /** @return string[] */
    public static function all(): array
    {
        return self::$sent;
    }

    public static function has(string $notifier): bool
    {
        return in_array($notifier, self::$sent, true);
    }

    /**
     * One sentence naming what went out, for the confirmation toast.
     * Empty when nothing sent, which is the normal case.
     */
    public static function message(): string
    {
        $sent = self::$sent;

        if ($sent === []) {
            return '';
        }

        if (count($sent) === 1) {
            return self::LABELS[$sent[0]] ?? '';
        }

        $parts = [];
        foreach ($sent as $notifier) {
            $label = self::LABELS[$notifier] ?? '';
            if ($label !== '') {
                $parts[] = rtrim(strtolower($label), '.');
            }
        }

        if ($parts === []) {
            return '';
        }

        $last = array_pop($parts);

        return ucfirst(implode(', ', $parts) . ' and ' . $last) . '.';
    }

    /** Test seam. Handlers do not need this; the request ends anyway. */
    public static function reset(): void
    {
        self::$sent = [];
    }
}
