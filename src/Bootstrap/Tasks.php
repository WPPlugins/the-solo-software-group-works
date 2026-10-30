<?php
// src/Bootstrap/Tasks.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Tasks\CleanupAiRecords;
use TSSG\Works\Tasks\CleanupDraftRecords;
use TSSG\Works\Tasks\CleanupImportFiles;
use TSSG\Works\Tasks\CleanupMessageLogs;
use TSSG\Works\Tasks\CleanupMessageQueue;
use TSSG\Works\Tasks\CleanupSoftDeletedRecords;
use TSSG\Works\Tasks\ProcessMessageQueue;
use TSSG\Works\Tasks\ReconcileCalendar;
use TSSG\Works\Tasks\RevalidateLicense;
use TSSG\Works\Tasks\SchedulerRunner;

/**
 * Registers the scheduled tasks and the runner that drives them.
 *
 * Each task extends AbstractTask and records its own interval
 * with the Scheduler; SchedulerRunner runs the due ones on
 * shutdown. The runner is not a task (it has no hook or
 * interval), so it registers once after the task loop. No
 * WP-Cron is used, so there is nothing to schedule or clear on
 * activation or deactivation. Core's tasks come first, then each
 * installed app's tasks() (Apps::merged()).
 */
final class Tasks
{
    private const TASKS = [
        ProcessMessageQueue::class,
        ReconcileCalendar::class,
        CleanupSoftDeletedRecords::class,
        CleanupDraftRecords::class,
        CleanupMessageLogs::class,
        CleanupMessageQueue::class,
        CleanupAiRecords::class,
        CleanupImportFiles::class,
        RevalidateLicense::class,
    ];

    public static function register(): void
    {
        // A task the build does not carry is skipped; the free build
        // omits the paid modules' tasks along with the modules.
        foreach (Apps::merged('tasks', self::TASKS) as $task) {
            if (class_exists($task)) {
                $task::register();
            }
        }

        SchedulerRunner::register();
    }
}
