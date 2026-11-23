<?php
// src/Bootstrap/UpgradeRunner.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use Throwable;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Database\Tables\MessageQueueTable;
use TSSG\Works\Service\CalendarReconciler;
use TSSG\Works\Service\IcsService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Tasks\ReconcileCalendar;
use TSSG\Works\Tasks\SchedulerRunner;
use TSSG\Works\Utils\BladeProtection;
use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\UploadProtection;

/**
 * Closes the update gap: activation hooks never run on an
 * update, so a version swap alone leaves dbDelta unseen, the
 * blade cache serving stale compiles against replaced sources,
 * and new rewrite rules unregistered. On admin load this
 * compares the plugin version constant to the last completed
 * version and runs the catch-up sequence when behind.
 *
 * An edition change is the same gap. When the free copy retires
 * itself because Pro was activated (the sibling guard at the top
 * of tssg-works.php), Pro's own activation hook never ran: on
 * that request the free copy's classes were the ones in memory.
 * So the edition that last completed this sequence is stamped
 * next to the version, and a different edition booting runs the
 * catch-up the same way a new version does.
 *
 * Sequence: dbDelta pass through DatabaseInstaller, versioned
 * steps for what dbDelta cannot express (core's and each installed
 * app's), any step an earlier pass owed, the work each app's
 * requests owed, blade cache clear, rewrite flush, then the version
 * and edition stamps. The stamps come last so a mid-sequence fatal
 * retries on the next admin load, which is why every step must be
 * idempotent.
 *
 * The dbDelta pass is forced: DatabaseInstaller::run(true) skips
 * its CURRENT_VERSION guard, so the schema and the seeders run on
 * every pass, whether the version or the edition changed. After
 * dbDelta it checks every declared column against the live table
 * and throws on a gap, so a failed ALTER retries rather than being
 * stamped and forgotten.
 *
 * Steps log and never fatal the site. A failure in the dbDelta
 * pass or a step is also kept in ERROR_OPTION until a pass
 * completes, and shown on Settings > System, the setup checklist
 * and the bug report, so it is visible without WP_DEBUG. The
 * equal-version early return costs two settings reads per admin
 * load, and one autoloaded option (the private-attachment flag).
 *
 * One step never fails the pass: the private-attachment marker
 * backfill (markPrivateAttachments()). Until it completes the media
 * listings keep their path check, so nothing private shows, while
 * holding the stamps for it would hold every task as well. A
 * failure is logged, and an admin load retries it every RETRY_DELAY
 * until it succeeds (retryPrivateMarkers()).
 *
 * A failed pass is retried, but not on every request: admin_init
 * fires on every admin-ajax call, heartbeat and logged-out public
 * calls included, and a forced pass that keeps failing would run
 * back to back for as long as there is traffic. The record carries
 * a retry time RETRY_DELAY ahead, and until then maybeRun() returns
 * before taking the lock. The wait holds only for the version and
 * edition that failed, so a fixed release or an edition switch
 * retries at once.
 *
 * Tasks wait in SchedulerRunner::tick() until both stamps match
 * the running code (isCurrent()), so new task code never runs
 * against an old schema. So does the work an app's requests owe
 * in the gap (the CRM's visit work: a save there, a renewal on the
 * public page say, owes it to the CRM's own list), which the pass
 * settles through each app's settleOwed() before the stamps. Work
 * owed while the pass runs, too late for it, or that a busy lock
 * or a request's budget left, is settled by the first tick after
 * the stamps (drainOwed()).
 * A tick never runs the catch-up itself: CronRunHandler ticks on
 * init, and WordPress defers a rewrite flush made before wp_loaded
 * to that hook, so a catch-up there would stamp both versions with
 * the update's new routes unsaved.
 */
final class UpgradeRunner
{
    /** The last failed pass, kept until a pass completes. */
    public const ERROR_OPTION = 'tssg_works_upgrade_error';

    /** The step a DatabaseInstaller failure is recorded under. */
    public const STEP_DATABASE = 'database';

    /** The step a schema failure met on plugin activation is recorded under. */
    public const STEP_ACTIVATION = 'activation';

    /** The step an app's owed work (settleOwed()) fails under, followed by its slug. */
    public const STEP_OWED = 'owed work';

    /**
     * Steps an earlier pass could not finish on the build it ran
     * on, as a list of 'Class::method' strings as steps() writes
     * them. A step that needs a class the free build does not carry
     * owes itself here (owe()) and returns; every later pass runs
     * it again until a build that carries the class finishes it
     * (settle()). Without this a site that crossed the step's
     * version on free would never get the work on returning to Pro,
     * since run() skips every entry at or below the stored version.
     * A 1.x pass stored the bare method name, which owedSteps()
     * still matches.
     */
    private const OWED_OPTION = 'tssg_works_upgrade_owed';

    private const LOCK_NAME = 'tssg_works_upgrade';
    private const LOCK_TTL  = 120;

    /**
     * When the update window for lock names closes, as a Unix time:
     * written by the pass that crosses from below 1.1.0, read by
     * legacyLockWindow(), deleted once past. Not autoloaded; the
     * tick reads it once per run. Remove in 1.2.
     */
    private const LEGACY_LOCK_OPTION = 'tssg_works_legacy_lock_until';

    /**
     * Seconds after that pass during which the tick's lock is also
     * taken under its pre-1.1.0 name (Lock::holdLegacy()): well past
     * CronRunHandler::RUN_BUDGET and the longest overrun of a task
     * started near the end of it, so a tick of the old release that
     * was running when the files were swapped has finished.
     */
    private const LEGACY_LOCK_WINDOW = 600;

    /**
     * Seconds a failed pass waits before an admin request retries
     * it. The System tab's Update hint says five minutes.
     */
    private const RETRY_DELAY = 300;

    /**
     * When an admin load may next retry the private-attachment
     * marker backfill a failure left pending, as a Unix time
     * (retryPrivateMarkers()). Read only while it is pending, and
     * deleted once it completes. Not autoloaded.
     */
    private const MARKERS_RETRY_OPTION = 'tssg_works_private_markers_retry';

    /**
     * Core's steps, version => list of methods for changes dbDelta
     * cannot express (dropped columns, shrunk enums, data
     * reconciliation): private static methods on this class, each
     * idempotent. Each installed app's upgradeSteps() adds its own
     * as 'Class::method' strings after core's for the same version
     * (steps()), and every list between the stored and current
     * version runs once, in ascending version order. A step that
     * needs a class the free build lacks owes itself (OWED_OPTION).
     * E.g.:
     *
     *   '0.2.0' => ['dropLegacyRecurringColumn'],
     */
    private const STEPS = [
        '1.0.7' => ['dropEditionSwitchOption'],
        '1.1.0' => ['queueCalendarRebuild', 'markPrivateAttachments'],
        '2.0.0' => ['relabelRoles', 'seedActiveApp'],
        '2.0.1' => ['dropQueueDedupIndex'],
    ];

    // -- Entry points

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'maybeRun']);
    }

    /**
     * Whether the last completed pass was this version and this
     * edition. False means the catch-up is still owed.
     */
    public static function isCurrent(): bool
    {
        return Settings::string(SettingKeys::INSTALLED_VERSION, '') === TSSG_WORKS_VERSION
            && Settings::string(SettingKeys::INSTALLED_EDITION, '') === self::edition();
    }

    public static function maybeRun(): void
    {
        if (self::isCurrent()) {
            self::retryPrivateMarkers();
            return;
        }

        if (self::waitingToRetry()) {
            return;
        }

        $stored        = Settings::string(SettingKeys::INSTALLED_VERSION, '');
        $storedEdition = Settings::string(SettingKeys::INSTALLED_EDITION, '');

        if (!Lock::acquire(self::LOCK_NAME, self::LOCK_TTL)) {
            return;
        }

        try {
            self::run($stored, $storedEdition);
        } finally {
            Lock::release(self::LOCK_NAME);
        }
    }

    /**
     * Whether Lock still takes the tick's lock under its pre-1.1.0
     * name as well: for LEGACY_LOCK_WINDOW seconds after the pass
     * that crossed from below 1.1.0. Lock::holdLegacy() asks this
     * only for the tick's name; a runner in memory without this
     * method is a release before 1.1.0, inside the window by
     * definition. Remove in 1.2.
     */
    public static function legacyLockWindow(): bool
    {
        $until = (int) get_option(self::LEGACY_LOCK_OPTION, 0);

        if ($until <= 0) {
            return false;
        }

        if ($until > time()) {
            return true;
        }

        delete_option(self::LEGACY_LOCK_OPTION);
        return false;
    }

    /**
     * The last recorded failure as message, step, from, to,
     * edition and at, or [] when the last pass completed (or none
     * has failed).
     */
    public static function lastError(): array
    {
        $error = get_option(self::ERROR_OPTION);

        if (!is_array($error) || !is_string($error['message'] ?? null) || $error['message'] === '') {
            return [];
        }

        $clean = [];
        foreach (['message', 'step', 'from', 'to', 'edition', 'at'] as $key) {
            $value       = $error[$key] ?? '';
            $clean[$key] = is_scalar($value) ? (string) $value : '';
        }

        return $clean;
    }

    /** The last failure as one line for a status row or a report, or ''. */
    public static function errorLine(): string
    {
        $error = self::lastError();

        if (!$error) {
            return '';
        }

        return sprintf(
            '%s to %s (%s) stopped at %s: %s',
            $error['from'] !== '' ? $error['from'] : 'a fresh install',
            $error['to'],
            $error['edition'],
            $error['step'],
            $error['message']
        );
    }

    /**
     * Records a schema failure DatabaseInstaller::activate() caught,
     * so activation still completes and the failure shows where a
     * runner failure does.
     *
     * Clearing the edition stamp leaves the catch-up owed, which
     * matters on a reactivation at the same version (the dev cycle,
     * or an admin trying to fix a failed update by hand): both
     * stamps are current there, so without it no runner pass would
     * retry the schema or ever clear this record, and tasks would
     * keep running against the gap. The version stamp stays, so the
     * pass that follows runs no step twice and does not take the
     * site for a fresh install.
     */
    public static function recordActivationFailure(Throwable $e): void
    {
        self::recordFailure(
            self::STEP_ACTIVATION,
            $e,
            Settings::string(SettingKeys::INSTALLED_VERSION, '')
        );

        Settings::delete(SettingKeys::INSTALLED_EDITION);
    }

    /**
     * Lets the next admin request retry a failed pass without
     * waiting out RETRY_DELAY. A completed activation calls it: the
     * admin may just have fixed what stopped the pass, and cycling
     * the plugin is the retry they reach for. The record stays
     * until that pass decides it, because activation runs no steps
     * and on a shipped build may return at the CURRENT_VERSION
     * guard without checking anything. A record always means a
     * pass is owed (the runner stamps only after a pass completes,
     * and recordActivationFailure() clears the edition stamp), so
     * the next pass either clears it or records the failure again.
     */
    public static function retryNow(): void
    {
        $error = get_option(self::ERROR_OPTION);

        if (is_array($error) && (int) ($error['retry_at'] ?? 0) > 0) {
            $error['retry_at'] = 0;
            update_option(self::ERROR_OPTION, $error, false);
        }
    }

    /**
     * Whether the last failed pass was for this version and edition
     * and its retry time has not come. Read only while a pass is
     * owed, so a current install never pays for it.
     */
    private static function waitingToRetry(): bool
    {
        $error = get_option(self::ERROR_OPTION);

        return is_array($error)
            && ($error['to'] ?? '') === TSSG_WORKS_VERSION
            && ($error['edition'] ?? '') === self::edition()
            && (int) ($error['retry_at'] ?? 0) > time();
    }

    /** The edition running now, as stamped: 'free' or 'pro'. */
    private static function edition(): string
    {
        return Edition::isFree() ? Edition::FREE : 'pro';
    }

    // -- The pass

    private static function run(string $stored, string $storedEdition): void
    {
        Log::debug(sprintf(
            '[UpgradeRunner] %s (%s) -> %s (%s)',
            $stored === '' ? '(fresh)' : $stored,
            $storedEdition === '' ? '(none)' : $storedEdition,
            TSSG_WORKS_VERSION,
            self::edition()
        ));

        // A fresh install is the one moment nobody has answered
        // what fronts this site, and the activation request came
        // through whatever does. Records the answer so consent
        // rows carry a visitor address rather than an edge server
        // from the first day.
        if ($stored === '') {
            ClientIp::seedDetected();
        }

        try {
            DatabaseInstaller::run(true);
        } catch (Throwable $e) {
            Log::debug('[UpgradeRunner] dbDelta pass failed: ' . $e->getMessage());
            self::recordFailure(self::STEP_DATABASE, $e, $stored);
            return;
        }

        // What a site installed today starts with, written once the
        // tables are there. Never an upgrade's: a site that came from
        // an earlier release has a stored version and keeps what it
        // has.
        if ($stored === '') {
            self::seedFreshDefaults();
        }

        $ran = [];

        foreach (self::steps() as $version => $steps) {
            if (version_compare($version, $stored, '<=')) {
                continue;
            }
            if (version_compare($version, TSSG_WORKS_VERSION, '>')) {
                continue;
            }

            foreach ($steps as $step) {
                $label = self::label($step);

                try {
                    $step();
                    $ran[] = $step;
                    Log::debug(
                        "[UpgradeRunner] step {$version} ({$label}) "
                        . match (true) {
                            in_array($step, self::owedSteps(), true)   => 'owed',
                            $step === self::class . '::markPrivateAttachments'
                                && UploadProtection::backfillPending() => 'left for a retry',
                            default                                    => 'done',
                        }
                    );
                } catch (Throwable $e) {
                    Log::debug("[UpgradeRunner] step {$version} ({$label}) failed: " . $e->getMessage());
                    self::recordFailure("{$version} {$label}", $e, $stored);
                    return;
                }
            }
        }

        // An owed step runs before the stamps, so no task (they wait
        // on isCurrent()) runs ahead of it. One this pass already ran
        // has owed or settled itself just now.
        foreach (array_diff(self::owedSteps(), $ran) as $step) {
            $label = self::label($step);

            try {
                $step();
                Log::debug("[UpgradeRunner] owed step ({$label}) run");
            } catch (Throwable $e) {
                Log::debug("[UpgradeRunner] owed step ({$label}) failed: " . $e->getMessage());
                self::recordFailure("owed {$label}", $e, $stored);
                return;
            }
        }

        // The work each app's requests owed before this pass (the
        // CRM's visit work for a service saved in the gap) is done
        // now, on the brought-forward schema and data, before the
        // stamps let its engine run unaided.
        foreach (Apps::all() as $app) {
            $slug = $app::SLUG;

            try {
                $app::settleOwed(null);
            } catch (Throwable $e) {
                Log::debug("[UpgradeRunner] owed {$slug} work failed: " . $e->getMessage());
                self::recordFailure(self::STEP_OWED . " ({$slug})", $e, $stored);
                return;
            }
        }

        self::clearBladeCache();
        flush_rewrite_rules();

        // Lock names changed at 1.1.0, and a tick of the old release
        // may still be running under its old name: the next ticks
        // take that name too for a while (Lock::holdLegacy()).
        if ($stored !== '' && version_compare($stored, '1.1.0', '<')) {
            update_option(self::LEGACY_LOCK_OPTION, time() + self::LEGACY_LOCK_WINDOW, false);
        }

        // The version this pass came from is what tells the
        // dashboard's "What's new" card that there is something new
        // to show; a fresh install never sets it.
        if ($stored !== '' && $stored !== TSSG_WORKS_VERSION) {
            Settings::set(SettingKeys::UPDATED_FROM, $stored);
        }

        Settings::set(SettingKeys::INSTALLED_VERSION, TSSG_WORKS_VERSION);
        Settings::set(SettingKeys::INSTALLED_EDITION, self::edition());
        delete_option(self::ERROR_OPTION);
    }

    /**
     * The two switches a new site starts with off, where every site
     * before pass 5 of the security review started with them on (the
     * owner's decisions D3 and D4): sends and payments by text
     * message, whose sender is known by a phone number, and sends and
     * payments from an AI app, where the yes is the app's word. Each
     * is one setting an administrator turns on under Settings, AI.
     * Written as 0, the value the settings page stores for off; a
     * site with neither row reads both as on, which is how an
     * upgraded site stays as it was with no step to run.
     */
    private static function seedFreshDefaults(): void
    {
        Settings::set(SettingKeys::AI_SMS_COMMITTED_ENABLED, 0);
        Settings::set(SettingKeys::AI_CONNECTOR_COMMITTED_ENABLED, 0);
    }

    /**
     * Keeps a failed pass where the admin can see it. Not
     * autoloaded: it is read by Settings > System, the setup
     * checklist and the bug report, and by maybeRun() only while
     * a pass is owed.
     *
     * 'at' is site time, for display; 'retry_at' is a Unix time,
     * so the wait does not shift with the site's timezone.
     */
    private static function recordFailure(string $step, Throwable $e, string $stored): void
    {
        update_option(self::ERROR_OPTION, [
            'message'  => $e->getMessage(),
            'step'     => $step,
            'from'     => $stored,
            'to'       => TSSG_WORKS_VERSION,
            'edition'  => self::edition(),
            'at'       => current_time('mysql'),
            'retry_at' => time() + self::RETRY_DELAY,
        ], false);
    }

    // -- Steps

    /**
     * Every step by version, ascending: core's STEPS as
     * 'Class::method' strings, then each installed app's
     * upgradeSteps() for the same version, in app order. Built once.
     *
     * @return array<string, list<string>>
     */
    private static function steps(): array
    {
        static $steps = null;

        if ($steps !== null) {
            return $steps;
        }

        $steps = [];

        foreach (self::STEPS as $version => $methods) {
            foreach ($methods as $method) {
                $steps[$version][] = self::class . '::' . $method;
            }
        }

        foreach (Apps::all() as $app) {
            foreach ($app::upgradeSteps() as $version => $list) {
                foreach ($list as $step) {
                    $steps[$version][] = $step;
                }
            }
        }

        uksort($steps, 'version_compare');

        return $steps;
    }

    /**
     * A step as the log and the failure record name it: the method
     * alone for one of core's, Class::method with the short class
     * name for an app's.
     */
    private static function label(string $step): string
    {
        [$class, $method] = explode('::', $step, 2);

        if ($class === self::class) {
            return $method;
        }

        return substr(strrchr('\\' . $class, '\\'), 1) . '::' . $method;
    }

    /**
     * Record a step this build cannot finish, for a later pass. A
     * step passes __METHOD__.
     */
    public static function owe(string $step): void
    {
        $owed = self::owedSteps();

        if (!in_array($step, $owed, true)) {
            $owed[] = $step;
            update_option(self::OWED_OPTION, $owed, false);
        }

        Log::debug('[UpgradeRunner] step ' . self::label($step) . ' owed until a build that carries its classes');
    }

    /**
     * Clear a step from the owed list once it has run to the end.
     * Costs one option read when nothing is owed.
     */
    public static function settle(string $step): void
    {
        $owed = self::owedSteps();

        if (!in_array($step, $owed, true)) {
            return;
        }

        $owed = array_values(array_diff($owed, [$step]));

        if ($owed) {
            update_option(self::OWED_OPTION, $owed, false);
        } else {
            delete_option(self::OWED_OPTION);
        }
    }

    /**
     * The owed steps, each as the 'Class::method' string steps()
     * lists it, keeping only the steps this build lists, since run()
     * calls each one. A name a 1.x pass stored (the bare method) is
     * matched by its method, and the next write stores the string.
     *
     * @return string[]
     */
    private static function owedSteps(): array
    {
        $stored = get_option(self::OWED_OPTION, []);
        $steps  = array_merge(...array_values(self::steps()));
        $owed   = [];

        foreach (is_array($stored) ? $stored : [] as $name) {
            foreach ($steps as $step) {
                if ($step === $name || $name === substr($step, strrpos($step, '::') + 2)) {
                    $owed[] = $step;
                    break;
                }
            }
        }

        return array_values(array_unique($owed));
    }

    // -- Owed work

    /**
     * Settle the work each app's requests owed once this version is
     * stamped: what was owed while the pass ran, after it had
     * settled, and what a busy lock or a request's budget left (the
     * CRM's visit work). Called by SchedulerRunner::tick() ahead of
     * the tasks, within $deadline. It takes the pass's own lock, so
     * a drain and a pass never settle at once; with nothing owed an
     * app's settle costs one option read.
     *
     * @return int Records settled
     */
    public static function drainOwed(float $deadline): int
    {
        if (!self::isCurrent() || !Lock::acquire(self::LOCK_NAME, self::LOCK_TTL)) {
            return 0;
        }

        $settled = 0;

        try {
            foreach (Apps::all() as $app) {
                if (microtime(true) >= $deadline) {
                    break;
                }

                $settled += $app::settleOwed($deadline);
            }
        } finally {
            Lock::release(self::LOCK_NAME);
        }

        return $settled;
    }

    // -- Core's steps

    /**
     * 1.0.7: the sibling guard no longer hands the surviving edition
     * a flag through this option; the edition stamp above replaced it.
     */
    private static function dropEditionSwitchOption(): void
    {
        delete_option('tssg_works_edition_switch');
    }

    /**
     * 1.1.0: the calendar starts empty. Queues a full rebuild, one
     * job per subject class, each class first seeded with what is
     * dated around today so the days people open fill first, which
     * ReconcileCalendar works through in chunks, on every tick while
     * the cursor holds them. The UID host is frozen first
     * (IcsService::domain()), so the rows carry the host the .ics
     * files 1.0.11 sent out already name, whatever the domain does
     * later.
     *
     * The update's own request then ticks at its shutdown, past the
     * TICK_MIN throttle (the old code's shutdown tick has usually
     * just stamped last_tick), so the seed starts draining at once
     * rather than on whatever request comes in a minute later. The
     * tick refuses to run until run() has stamped the version, so a
     * later step that fails leaves it a no-op. The page the update
     * renders still reads the table before that tick: Part 14.
     */
    private static function queueCalendarRebuild(): void
    {
        IcsService::domain();
        CalendarReconciler::queueRebuild();
        SchedulerRunner::requestImmediateTick(ReconcileCalendar::class);
    }

    /**
     * 1.1.0: media listings leave private attachments out by a
     * marker meta rather than a meta query on the file path
     * (UploadProtection), so every one already stored gets it.
     *
     * A failed backfill does not fail the pass. It writes no flag, so
     * the listings keep the path check and every private file stays
     * out of them meanwhile; the failure is logged, and an admin load
     * tries again once RETRY_DELAY has passed (retryPrivateMarkers()).
     */
    private static function markPrivateAttachments(): void
    {
        try {
            UploadProtection::backfillMarkers();
        } catch (Throwable $e) {
            update_option(self::MARKERS_RETRY_OPTION, time() + self::RETRY_DELAY, false);
            Log::debug('[UpgradeRunner] private attachment markers left for a retry: ' . $e->getMessage());
            return;
        }

        delete_option(self::MARKERS_RETRY_OPTION);
    }

    /**
     * 2.0.0: the four roles read Servicer, Works User, Works Manager
     * and Works Admin (ROLES.md, Labels). The version-gated role
     * sync relabels too; this reaches a site whose sync has not run
     * by the time the pass stamps the version.
     */
    private static function relabelRoles(): void
    {
        RoleInstaller::relabelRoles();
    }

    /**
     * 2.0.0: the first login after the update lands where it always
     * did. Every field user with no stored choice gets the first
     * installed app, the CRM; one with a choice keeps it.
     * Apps::active() falls back the same way when nothing is stored,
     * so this seeds what the Team tab and the assistant read rather
     * than changing where anyone lands (APPS.md, The active app).
     */
    private static function seedActiveApp(): void
    {
        $slug = (string) (array_key_first(Apps::all()) ?? '');

        if ($slug === '') {
            return;
        }

        foreach (get_users(['capability' => Access::CAP_FIELD, 'fields' => 'ID']) as $userId) {
            $userId = (int) $userId;

            if (UserSettings::string(UserSettingKeys::ACTIVE_APP, '', $userId) === '') {
                UserSettings::set(UserSettingKeys::ACTIVE_APP, $slug, $userId);
            }
        }
    }

    /**
     * 2.0.1: the queue's unique key is declared as uq_message now.
     * status left uq_dedup's column list on 10 August 2026, but
     * dbDelta never drops or alters an index, so a table created
     * before then kept the seven-column key and every pass tried to
     * add the six-column one under the same name, which the server
     * refused. dbDelta adds uq_message beside the old key; the old
     * key goes here, once the new one is in place. A pass that finds
     * it missing (the add failed, as it does when the table already
     * holds rows the tighter key refuses) leaves uq_dedup for the
     * next pass rather than leave the queue with no unique key.
     */
    private static function dropQueueDedupIndex(): void
    {
        if (!MessageQueueTable::hasIndex('uq_message')) {
            Log::debug('[UpgradeRunner] uq_message is not on the message queue yet; uq_dedup stays until it is');
            return;
        }

        MessageQueueTable::dropIndexIfExists('uq_dedup');
    }

    /**
     * Retry a private-attachment marker backfill a failure left
     * pending, on an admin load once the stamps are current and its
     * retry time has come, under the pass's lock. Costs nothing once
     * the backfill has completed, since the flag it writes is
     * autoloaded; until then a statement that keeps failing runs at
     * most once per RETRY_DELAY, whatever the traffic.
     */
    private static function retryPrivateMarkers(): void
    {
        if (!UploadProtection::backfillPending()) {
            return;
        }

        if ((int) get_option(self::MARKERS_RETRY_OPTION, 0) > time()) {
            return;
        }

        if (!Lock::acquire(self::LOCK_NAME, self::LOCK_TTL)) {
            return;
        }

        try {
            self::markPrivateAttachments();
        } finally {
            Lock::release(self::LOCK_NAME);
        }

        if (!UploadProtection::backfillPending()) {
            Log::debug('[UpgradeRunner] private attachment markers backfilled on a retry');
        }
    }

    /**
     * On customer sites this is the only thing that ever clears
     * the compiled blade cache; the per-request dev clear in
     * bootstrap-blade.php does not ship.
     */
    private static function clearBladeCache(): void
    {
        // BladeProtection owns the cache location and knows which
        // files in it are its own deny rules rather than compiled
        // templates, so the purge goes through it.
        BladeProtection::purgeCompiled();
    }
}
