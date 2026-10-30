<?php
// src/Handlers/CronActionHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Tasks\Scheduler;
use TSSG\Works\Tasks\SchedulerRunner;

/**
 * Settings > System actions for the scheduler.
 *
 *   tssg_cron_run         run one tick now and report how many
 *                         tasks fired
 *   tssg_cron_regenerate  mint a new cron token and return the
 *                         new URL
 *
 * Run now deliberately does not record an external hit, so a
 * manual test never suppresses the setup nudge. Only a real
 * recurring cron hitting the endpoint does that. Admin-only via
 * the inherited manage_options capability.
 */
final class CronActionHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_cron_action';
    }

    protected static function actions(): array
    {
        return [
            'tssg_cron_run'        => 'runNow',
            'tssg_cron_regenerate' => 'regenerateToken',
        ];
    }

    public static function runNow(): array
    {
        $ran  = SchedulerRunner::tick();
        $noun = $ran === 1 ? 'task' : 'tasks';

        return [
            'ran'            => $ran,
            'last_run_human' => 'just now',
            'message'        => "Ran. {$ran} {$noun} processed.",
        ];
    }

    public static function regenerateToken(): array
    {
        Scheduler::regenerateToken();

        return [
            'url'     => Scheduler::cronUrl(),
            'message' => 'New URL generated. Update any external cron with it.',
        ];
    }
}
