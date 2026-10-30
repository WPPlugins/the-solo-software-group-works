<?php
// src/Tasks/ReconcileCalendar.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Service\CalendarReconciler;

/**
 * Calendar worker. Runs on the scheduler's 5-minute interval, in
 * both builds: every calendar subject ships in the free build.
 *
 * Saves keep the calendar current on their own; this task catches
 * what a save could not finish and checks the rest:
 *
 *   1. Drains the retry list, the subjects whose reconcile threw
 *      inside a save. A subject that has gone since is forgotten.
 *   2. Once a site-local day, queues the daily pass on the rebuild
 *      cursor: an orphan sweep and a re-declare of everything dated
 *      today-7 to today+30, per subject class, then the drift count
 *      that SystemReport shows. A non-zero count is a bug report in
 *      waiting.
 *   3. Walks the rebuild cursor one page of
 *      CalendarReconciler::PAGE_SIZE subjects at a time: rebuilds an
 *      upgrade step or a large parent change queued, which go ahead
 *      of the daily pass even while it runs, then the daily pass.
 *
 * Time-budgeted: everything shares one BUDGET_SECONDS budget, and
 * the cursor stops between pages once it is spent. A job cut short
 * keeps its place on the cursor and resumes on the next tick, so a
 * large rebuild drains across ticks with no self-scheduled
 * follow-up. While the cursor holds jobs the task is due on every
 * tick (hasPendingWork(), which Scheduler::isDue() asks), not every
 * five minutes. The time limit is never raised.
 */
class ReconcileCalendar extends AbstractTask
{
    // Copies ClientImportService::CHUNK_BUDGET_SECONDS: long enough
    // for a few pages, short enough to leave the tick room.
    private const BUDGET_SECONDS = 8.0;

    protected static function hook(): string
    {
        return 'tssg_reconcile_calendar';
    }

    protected static function intervalSeconds(): int
    {
        return 300;
    }

    /** A rebuild or the daily pass is on the cursor. */
    public static function hasPendingWork(): bool
    {
        return CalendarReconciler::hasQueuedJobs();
    }

    protected static function handle(): void
    {
        $deadline = microtime(true) + self::BUDGET_SECONDS;

        $retried = CalendarReconciler::drainRetries($deadline);
        $daily   = CalendarReconciler::startDailyPass();

        $pages      = 0;
        $reconciled = 0;
        $changed    = 0;
        $removed    = 0;
        $drift      = false;

        while (microtime(true) < $deadline) {
            $page = CalendarReconciler::runRebuildPage();
            if ($page === null) {
                break;
            }

            $pages++;
            $reconciled += $page['reconciled'];
            $changed    += $page['changed'];
            $removed    += $page['removed'];

            if ($page['phase'] === 'drift') {
                $drift = true;
            }
        }

        if ($retried || $daily || $pages) {
            static::log(
                "retried={$retried} pages={$pages} reconciled={$reconciled} changed={$changed} orphans={$removed}"
                . ($daily ? ' daily pass queued' : '')
                . ($drift ? ' drift=' . CalendarReconciler::driftLine() : '')
            );
        }
    }
}
