<?php
// src/Tasks/Scheduler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\Response;

/**
 * Scheduler state and task registry.
 *
 * Owns everything the task system needs to know without WP-Cron:
 * an in-memory map of each task's interval (built per request as
 * tasks register) and a persisted record of when each task last
 * ran. "Due" is simply now minus last-run being at least the
 * interval, so it is always correct and needs no event to be
 * scheduled.
 *
 * Two options back this:
 *   tssg_works_scheduler   autoloaded runtime state (tasks, ticks)
 *   tssg_works_cron_token  the external-cron token (not autoloaded)
 *
 * Neither is a SettingKeys entry; both are runtime state, not
 * user-editable config.
 */
final class Scheduler
{
    private const OPTION       = 'tssg_works_scheduler';
    private const TOKEN_OPTION = 'tssg_works_cron_token';

    private const DEFAULT_INTERVAL = 86400;
    private const TOKEN_LENGTH     = 40;

    /**
     * License feature per task, for the runner's tier gate. Core
     * maps the one paid task of its own, the reading of the
     * business's mailboxes: the infrastructure tasks (queue
     * processing, cleanups, license revalidation) run untiered on
     * every install. Each installed app's taskFeatures() adds its
     * paid tasks; a task for a paid feature must be mapped here or
     * there, or it runs below its tier.
     *
     * @var array<class-string<AbstractTask>, string>
     */
    private const TASK_FEATURES = [
        SyncMailboxes::class => Access::FEATURE_MAIL,
        // The backup and auto-clean are the inbox's; the exports a
        // person asks for are built whatever the license says
        // (BuildMailExports), so they are not mapped.
        BackupMailboxes::class => Access::FEATURE_MAIL,
        CleanMail::class       => Access::FEATURE_MAIL,
        // Snooze, the nudge and the morning digest (MAIL.md, Part 14)
        MailReminders::class   => Access::FEATURE_MAIL,
        MailDigest::class      => Access::FEATURE_MAIL,
    ];

    /** @var array<class-string<AbstractTask>, int> class => interval seconds */
    private static array $registry = [];

    // -- Registry (per request) -------------------------------------------

    public static function register(string $class, int $intervalSeconds): void
    {
        self::$registry[$class] = $intervalSeconds;
    }

    /** @return array<int, class-string<AbstractTask>> */
    public static function tasks(): array
    {
        return array_keys(self::$registry);
    }

    public static function intervalOf(string $class): int
    {
        return self::$registry[$class] ?? self::DEFAULT_INTERVAL;
    }

    /** License feature gating a task; '' means infrastructure. */
    public static function featureOf(string $class): string
    {
        return Apps::merged('taskFeatures', self::TASK_FEATURES)[$class] ?? '';
    }

    // -- Due / last-run ----------------------------------------------------

    /**
     * Due once its interval has passed, or on every tick while the
     * task says it has a backlog (an optional static
     * hasPendingWork(), such as ReconcileCalendar's rebuild cursor),
     * so a queue drains at the tick rate rather than the interval.
     */
    public static function isDue(string $class): bool
    {
        if (method_exists($class, 'hasPendingWork') && $class::hasPendingWork()) {
            return true;
        }

        $state = self::state();
        $last  = (int) ($state['tasks'][$class::eventHook()] ?? 0);

        return (time() - $last) >= self::intervalOf($class);
    }

    public static function markRan(string $class): void
    {
        $hook = $class::eventHook();
        self::mutate(static function (array $state) use ($hook): array {
            $state['tasks'][$hook] = time();
            return $state;
        });
    }

    // -- Tick bookkeeping --------------------------------------------------

    public static function stampTick(): void
    {
        self::mutate(static function (array $state): array {
            $state['last_tick'] = time();
            return $state;
        });
    }

    public static function lastTick(): int
    {
        return (int) (self::state()['last_tick'] ?? 0);
    }

    // -- External-cron tracking -------------------------------------------

    public static function recordExternalHit(): void
    {
        self::mutate(static function (array $state): array {
            $state['external_last_hit'] = time();
            return $state;
        });
    }

    public static function externalHitSeen(): bool
    {
        return (int) (self::state()['external_last_hit'] ?? 0) > 0;
    }

    // -- Cron token --------------------------------------------------------

    /** Current token, minting one on first read if absent. */
    public static function cronToken(): string
    {
        $token = (string) get_option(self::TOKEN_OPTION, '');
        if ($token === '') {
            $token = self::generateToken();
            add_option(self::TOKEN_OPTION, $token, '', 'no');
        }
        return $token;
    }

    /** Mint a fresh token, invalidating the old URL. Returns it. */
    public static function regenerateToken(): string
    {
        $token = self::generateToken();
        update_option(self::TOKEN_OPTION, $token, 'no');
        return $token;
    }

    /**
     * Constant-time token check for the run endpoint. Does not
     * mint a token: a public request must never write one.
     */
    public static function tokenMatches(string $given): bool
    {
        $stored = (string) get_option(self::TOKEN_OPTION, '');
        return $stored !== '' && hash_equals($stored, $given);
    }

    /** The full external-cron URL, token filled in. */
    public static function cronUrl(): string
    {
        return home_url('/?tssg_cron=' . self::cronToken());
    }

    /**
     * The line a host's cron runs to call that URL: what the
     * Background Tasks panel prints for a person to paste, and what
     * Mail's checkup adds at the host in one press where it can
     * (MAIL.md, Part 8).
     */
    public static function cronCommand(): string
    {
        return 'wget -q -O /dev/null "' . self::cronUrl() . '"';
    }

    // -- The Background Tasks panel ---------------------------------------

    /**
     * What the Background Tasks panel shows, on Settings > System and
     * in the install wizard, which draw the one partial: when a tick
     * last ran, the run URL, and whether this host holds a page open
     * for the length of a tick (Response::canFinish()), which the
     * panel says where it is so.
     *
     * @return array{last_run_human: string, url: string, command: string, held: bool}
     */
    public static function panel(): array
    {
        $lastTick = self::lastTick();

        return [
            'last_run_human' => $lastTick > 0
                ? human_time_diff($lastTick, time()) . ' ago'
                : 'Never',
            'url'            => self::cronUrl(),
            'command'        => self::cronCommand(),
            'held'           => !Response::canFinish(),
        ];
    }

    // -- Internal ----------------------------------------------------------

    private static function state(): array
    {
        $state = get_option(self::OPTION, []);
        if (!is_array($state)) {
            $state = [];
        }

        $state += ['tasks' => [], 'last_tick' => 0, 'external_last_hit' => 0];
        if (!is_array($state['tasks'])) {
            $state['tasks'] = [];
        }

        return $state;
    }

    /**
     * Read-modify-write the state option through a single helper so
     * a concurrent write only ever loses on the same key, never on
     * a sibling key. Autoloaded so reads stay free.
     *
     * @param callable(array):array $fn
     */
    private static function mutate(callable $fn): void
    {
        update_option(self::OPTION, $fn(self::state()), true);
    }

    private static function generateToken(): string
    {
        // Alphanumeric only: URL-safe with no escaping. Minted
        // through Crypt so the secret is never handed to a
        // filterable WordPress generator on its way out.
        return Crypt::urlToken(self::TOKEN_LENGTH);
    }
}
