<?php
// src/Tasks/SchedulerRunner.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\RoleInstaller;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Response;

/**
 * Drives task execution.
 *
 * The primary trigger is opportunistic: a tick runs on shutdown,
 * after the response is flushed, throttled so it costs at most one
 * run per minute regardless of traffic. A single global lock means
 * only one tick runs site-wide at a time, so the same tick() can
 * be driven from any number of triggers (traffic, the external
 * cron endpoint, a send-now kick) with no risk of double work.
 *
 * The invisible-work setup (closing the response, surviving a
 * disconnect) lives in onShutdown, the path that needs it. tick()
 * stays pure so the cron endpoint can call it synchronously and
 * report a count.
 *
 * Where the host cannot close the response (mod_php, CGI), a tick is
 * time somebody's page or save spends waiting, so such a request
 * leaves it to one nobody watches and carries a tick only when none
 * has run for HELD_TICK_MIN (throttle()).
 *
 * A tick never raises PHP's time limit. It runs against a wall-clock
 * budget under the default 30 seconds and stops starting tasks once
 * the budget is spent; a task not reached is still due and runs on
 * the next tick.
 *
 * Nothing runs while an update's catch-up is still owed
 * (UpgradeRunner::isCurrent()), nor in the update's own request,
 * once the files on disk are another release's (filesChanged()); the
 * catch-up itself stays on admin_init and is never started from
 * here. Once it is current,
 * a tick first settles the work an app's requests had to owe, the
 * CRM's visit work (UpgradeRunner::drainOwed(), each app's
 * settleOwed()), within OWED_BUDGET, then finishes the role-change
 * settles a request's budget cut off
 * (RoleInstaller::drainOwedSettles()), within SETTLE_BUDGET.
 */
final class SchedulerRunner
{
    /** Minimum seconds between opportunistic (traffic) ticks. */
    private const TICK_MIN = 60;

    /**
     * The same minimum for a request somebody is waiting on, where
     * the host cannot close the response before the tick. Longer
     * than the gap of a five-minute cron, so a page or a save carries
     * a tick only when nothing else has.
     */
    private const HELD_TICK_MIN = 360;

    private const LOCK_NAME = 'tssg_works_tick';

    /** Lock lifetime, longer than the worst-case tick. */
    private const LOCK_TTL = 120;

    /** Wall-clock budget, in seconds, for a tick driven from shutdown. */
    private const TICK_BUDGET = 20;

    /**
     * The slice of a tick's budget, in seconds, the work the apps'
     * requests owed (the CRM's visit work) may take ahead of the
     * tasks.
     */
    private const OWED_BUDGET = 8;

    /**
     * The slice, in seconds, the owed role-change settles may take
     * after it (RoleInstaller::drainOwedSettles()).
     */
    private const SETTLE_BUDGET = 5;

    private static bool $force = false;

    /** @var array<class-string<AbstractTask>, true> run regardless of interval */
    private static array $forceTasks = [];

    /** Set by skipThisRequest(); read once, at shutdown. */
    private static bool $skip = false;

    /**
     * Forced tasks a request owed when it could not let its own
     * tick run: a send-now confirmed from an AI app on a host that
     * cannot close the connection before the script ends. Autoloaded
     * while it exists, so every request sees it at no extra query;
     * the next tick from any trigger runs them and deletes it.
     */
    private const OWED_OPTION = 'tssg_works_tick_owed';

    public static function register(): void
    {
        add_action('shutdown', [self::class, 'onShutdown'], PHP_INT_MAX);
    }

    /**
     * Force a tick on this request's shutdown regardless of the
     * throttle. Pass a task class to also run that task regardless
     * of its interval, which is what a send-now needs: the queue
     * worker must drain the new rows now even if it ran moments
     * ago. With no argument it just lifts the tick throttle.
     *
     * @param class-string<AbstractTask> $forceClass
     */
    public static function requestImmediateTick(string $forceClass = ''): void
    {
        self::$force = true;
        if ($forceClass !== '') {
            self::$forceTasks[$forceClass] = true;
        }
    }

    /**
     * Keep the shutdown tick off this request: one that answers a
     * caller with a hard timeout and cannot close the connection
     * before the script ends (an AI app's answer without PHP-FPM or
     * LiteSpeed, the AI app sign-in pages), where a tick would hold
     * the answer past it. A send-now the request asked for is not
     * dropped: onShutdown() owes it to the next tick.
     */
    public static function skipThisRequest(): void
    {
        self::$skip = true;
    }

    public static function onShutdown(): void
    {
        // A request another plugin stops while WordPress is still
        // loading (a firewall that blocks it as its plugin loads, say)
        // reaches shutdown before init, and before pluggable.php: Lock
        // keys its name with wp_salt(), which is not defined yet, and
        // the tasks need what init sets up. Nothing such a request ran
        // can have asked for a tick or owed one, so the next request
        // carries it. The dev site's log held six such crashes on
        // 4 December 2026.
        if (!did_action('init')) {
            return;
        }

        if (self::$skip) {
            self::oweForcedTasks();
            return;
        }

        // A request that died inside Transaction::run() (a fatal error,
        // the host's time limit) reaches shutdown with its transaction
        // still open on the connection, and closing the connection rolls
        // it back. A tick run here would write inside it: its marks
        // would vanish with the rest while what it sent stayed sent, and
        // the next tick would send again. The next request carries the
        // tick instead (security pass 5, R4 P15).
        if (Transaction::isOpen()) {
            self::oweForcedTasks();
            return;
        }

        // Owed work lifts the throttle, so the first request after a
        // skipped send-now delivers it.
        if (!self::$force && self::owedTasks() === [] && (time() - Scheduler::lastTick()) < self::throttle()) {
            return;
        }

        // We will tick. Close the response so the visitor never
        // waits (FPM or LiteSpeed), and keep running if they
        // disconnect.
        Response::finish();

        self::tick(self::TICK_BUDGET);
    }

    /**
     * Seconds the last tick must be old before this request carries
     * the next one. TICK_MIN wherever the response closes first
     * (Response::canFinish()). Where it cannot, the tick's work is
     * time the person's page or save spends waiting, so the request
     * leaves the tick to one nobody watches (unwatched()), which
     * keeps the one-minute pace while an admin screen is open, and
     * carries one itself once none has run for HELD_TICK_MIN: a site
     * with visitors, no admin screen open and no cron on the run
     * URL, the case the opportunistic tick exists for.
     */
    private static function throttle(): int
    {
        return Response::canFinish() || self::unwatched()
            ? self::TICK_MIN
            : self::HELD_TICK_MIN;
    }

    /**
     * Whether nobody is waiting on this request's answer: WordPress's
     * heartbeat, which every open admin screen sends about once a
     * minute and reads in the background, and WordPress's own cron
     * request. Asked at shutdown, when the heartbeat's action has
     * fired, so no request input is read to tell.
     */
    private static function unwatched(): bool
    {
        return wp_doing_cron()
            || did_action('wp_ajax_heartbeat') > 0
            || did_action('wp_ajax_nopriv_heartbeat') > 0;
    }

    /**
     * Run every due task once, lock-guarded, within a wall-clock
     * budget in seconds. Returns the number of tasks that ran.
     * Callers needing invisibility set that up before calling; this
     * method does not touch the response.
     */
    public static function tick(int $budget = self::TICK_BUDGET): int
    {
        // New task code never runs against an old schema. Shutdown,
        // CronRunHandler and CronActionHandler all pass through here.
        if (!UpgradeRunner::isCurrent() || self::filesChanged()) {
            return 0;
        }

        if (!Lock::acquire(self::LOCK_NAME, self::LOCK_TTL)) {
            return 0;
        }

        $start = microtime(true);
        $ran   = 0;
        try {
            // A send-now a skipped request owed runs on this tick,
            // whatever started it: a page, the cron endpoint, Run now.
            $owed = self::takeOwedTasks();
            foreach ($owed as $class) {
                self::$forceTasks[$class] = true;
            }
            $reached = [];

            // Work a request had to owe (the CRM's visit work in an
            // update's gap, behind a busy booking lock or past a bulk
            // restore's budget) goes first, on a slice of the budget.
            UpgradeRunner::drainOwed($start + min($budget, self::OWED_BUDGET));

            // Then the role changes whose reminder walk a request's
            // settle pass could not finish, on a slice of their own.
            RoleInstaller::drainOwedSettles(microtime(true) + min($budget, self::SETTLE_BUDGET));

            foreach (Scheduler::tasks() as $class) {
                // Out of budget: leave the rest due for the next tick
                // rather than run past the request's time limit.
                if ((microtime(true) - $start) >= $budget) {
                    break;
                }
                $reached[] = $class;
                $feature = Scheduler::featureOf($class);
                if ($feature !== '' && !Access::allows($feature)) {
                    continue;
                }
                if (isset(self::$forceTasks[$class]) || Scheduler::isDue($class)) {
                    $class::run();
                    $ran++;
                }
            }

            // An owed task the budget did not reach stays owed.
            $unreached = array_values(array_diff($owed, $reached));
            if ($unreached !== []) {
                self::owe($unreached);
            }

            Scheduler::stampTick();
        } finally {
            Lock::release(self::LOCK_NAME);
        }

        return $ran;
    }

    /** Record the forced tasks of a request that skipped its tick. */
    private static function oweForcedTasks(): void
    {
        if (self::$forceTasks !== []) {
            self::owe(array_keys(self::$forceTasks));
        }
    }

    /**
     * Add task classes to the owed list. Only registered tasks are
     * kept, so an entry no tick can run never lifts the throttle.
     *
     * @param array<int, string> $classes
     */
    private static function owe(array $classes): void
    {
        $owed = array_values(array_intersect(
            array_unique(array_merge(self::owedTasks(), $classes)),
            Scheduler::tasks()
        ));

        if ($owed !== []) {
            update_option(self::OWED_OPTION, $owed, true);
        }
    }

    /**
     * The owed task classes, read from the autoloaded options this
     * request already holds, so a request that owes nothing pays no
     * query to find out.
     *
     * @return array<int, class-string<AbstractTask>>
     */
    private static function owedTasks(): array
    {
        $all = wp_load_alloptions();

        if (!isset($all[self::OWED_OPTION])) {
            return [];
        }

        $owed = maybe_unserialize($all[self::OWED_OPTION]);

        return is_array($owed) ? array_values(array_filter($owed, 'is_string')) : [];
    }

    /**
     * Take the owed tasks for this tick. Called under the tick lock
     * and cleared before they run, so a send-now owed while they
     * run is left for the next tick rather than erased.
     *
     * @return array<int, class-string<AbstractTask>>
     */
    private static function takeOwedTasks(): array
    {
        $owed = self::owedTasks();

        if ($owed !== []) {
            delete_option(self::OWED_OPTION);
        }

        return array_values(array_intersect($owed, Scheduler::tasks()));
    }

    /**
     * Whether the plugin's files are no longer the release this
     * request booted: the update's own request (a Plugins-screen
     * update, an auto-update, `wp plugin update`) swaps them while
     * this release's classes stay in memory, and any class loaded
     * after that comes from the next release, against a schema its
     * catch-up has not brought forward. isCurrent() cannot tell, as
     * it compares the stored version with this release's constant.
     * A missing or unreadable header counts as changed. One header
     * read, at most once per tick.
     */
    private static function filesChanged(): bool
    {
        // Mid-swap the file can be gone, and get_file_data() warns.
        if (!is_readable(TSSG_WORKS_PLUGIN_FILE)) {
            return true;
        }

        $header = get_file_data(TSSG_WORKS_PLUGIN_FILE, ['Version' => 'Version']);

        return ($header['Version'] ?? '') !== TSSG_WORKS_VERSION;
    }
}
