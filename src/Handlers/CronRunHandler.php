<?php
// src/Handlers/CronRunHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Tasks\Scheduler;
use TSSG\Works\Tasks\SchedulerRunner;

/**
 * External-cron escape hatch.
 *
 * A tokenized GET endpoint a real cron can poll on a fixed
 * cadence, so timing does not depend on site traffic. Mirrors the
 * webhook idiom (intercept on init priority 1, query-var trigger)
 * but uses GET plus a shared token because cron callers issue GET
 * and cannot sign a request body. Does not extend
 * AbstractWebhookHandler, which forces POST.
 *
 * A query var on the home URL is the most universally reachable
 * entry on any WordPress site and is permalink-independent.
 */
final class CronRunHandler
{
    private const QUERY_PARAM = 'tssg_cron';

    /**
     * Wall-clock budget for one tick, in seconds. Under the default
     * 30-second PHP limit with room to answer, so the tick never needs
     * to raise the limit; a task not reached runs on the next call.
     */
    private const RUN_BUDGET = 25;

    public static function register(): void
    {
        add_action('init', [self::class, 'intercept'], 1);
    }

    public static function intercept(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- external cron endpoint; the shared token is compared with hash_equals() in Scheduler::tokenMatches()
        if (!isset($_GET[self::QUERY_PARAM])) {
            return;
        }

        $given = sanitize_text_field(wp_unslash($_GET[self::QUERY_PARAM]));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if (!Scheduler::tokenMatches($given)) {
            status_header(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Forbidden';
            exit;
        }

        Scheduler::recordExternalHit();

        // The cron caller waits for the response, so run inline and
        // report the count. Survive a disconnect mid-drain.
        ignore_user_abort(true);

        $ran = SchedulerRunner::tick(self::RUN_BUDGET);

        status_header(200);
        header('Content-Type: application/json');
        echo wp_json_encode(['ran' => $ran]);
        exit;
    }
}
