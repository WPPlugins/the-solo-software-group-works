<?php
// src/Notifications/NotificationSuppression.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Notifications;

defined('ABSPATH') || exit;

/**
 * Per-request switch that holds back automation which would
 * otherwise reach a client as a side effect of a write.
 *
 * Two callers need it, for the same reason from opposite ends.
 * An import promotes hundreds of drafts in one run and must not
 * fire hundreds of welcomes. The assistant performs reviewable
 * writes, which by definition reach no client, so a promotion it
 * causes must not send either; the operator is offered the
 * onboarding messages afterwards as their own confirmed step.
 *
 * The flag never persists. A request that did not set it is
 * never suppressed, so nothing can leave automation switched off
 * for a later request. Callers that set it are responsible for
 * clearing it, which means a finally block wherever the work in
 * between can throw.
 *
 * It is a depth and not a switch: the assistant's base holds it
 * for the whole of a reviewable tool's run
 * (AbstractAiTool::execute()), and a tool that also holds it
 * around one step of its own gives back only its own hold. While
 * it was a switch, the inner clear lifted the outer hold with it.
 */
final class NotificationSuppression
{
    private static int $depth = 0;

    public static function suppress(bool $on): void
    {
        self::$depth = $on ? self::$depth + 1 : max(0, self::$depth - 1);
    }

    public static function suppressed(): bool
    {
        return self::$depth > 0;
    }
}
