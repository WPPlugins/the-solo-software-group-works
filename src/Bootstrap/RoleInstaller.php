<?php
// src/Bootstrap/RoleInstaller.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\AI\Mcp\OAuth\GrantService;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Mail\TeamMail;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Response;

/**
 * Defines the tssg roles and tier capabilities, mirroring
 * DatabaseInstaller. sync() is idempotent and declarative:
 * each tssg role ends up with exactly its Access bundle and the
 * name ROLE_LABELS gives it (relabelRoles()), and the WordPress
 * administrator role gets every tier cap.
 *
 * Plugin updates do not fire the activation hook, so a
 * version-gated re-run on admin_init picks up bundle changes:
 * set CURRENT_VERSION to the release version whenever
 * Access::ROLE_LABELS, ROLE_CAPS or allCaps() changes;
 * bin/build-release.sh refuses a release that does not. The
 * cost in steady state is one option read per admin request.
 *
 * The user_has_cap filter grants every tier cap, and every app
 * grant, to anyone who can manage_options, so WordPress admins
 * are immune to capability drift even before a sync runs. The
 * owner is never locked out.
 *
 * The same filter makes any tier above the floor imply the
 * field tier. The sync cannot cover the first request after an
 * update: WordPress checks a menu page's capability in menu.php,
 * before admin_init, so a Works User whose stored role predates
 * the field tier would be refused the dashboard on every reload
 * until some other request synced it. The implication also
 * covers core granted directly or through a role editor, which
 * the sync never touches.
 *
 * The field grants (Access::FIELD_GRANTS) and the app grants
 * (Access::appGrants()) are per-user capabilities outside every
 * bundle, so the sync never touches them either. A role change
 * strips the field grants wherever it is made: TeamRoleHandler
 * strips them itself, and the set_user_role, add_user_role and
 * remove_user_role hooks catch the Users screen, wp-cli and any
 * other plugin, so a grant never outlives the role it was given
 * for. An app grant survives a tier change and goes only when no
 * Works role is left (settleAppGrants(), on the same hooks).
 *
 * The same hooks note the account for a pass at the end of the
 * request (settleRoleChanges()), which reads only the final
 * capabilities: an account left without field access has its
 * calendar feed retired, and the reminders each installed app
 * addresses to it are converged either way (settleRoleChange();
 * the CRM's are the project and task reminders it gets as a lead,
 * then its visits'), so a role removed cancels them and a role
 * given back brings them back; what the pass's budget cuts off
 * is owed and finished by the tick (drainOwedSettles()). Deferring
 * it means a Team-tab tier swap, or a remove-then-add in one
 * request, retires nothing. Only a change that can touch Works
 * access is noted (noteRoleChange()), so a new subscriber or a
 * store checkout costs nothing at the end of its request. Changes
 * that fire no role hook (a role's caps edited, a role deleted,
 * meta written directly) are caught later: the feed retires itself
 * on its next poll, and the reminder gates (ServiceReminderGates,
 * TaskService::stillIncomplete(), JobService::stillScheduled())
 * refuse a send at dispatch.
 */
final class RoleInstaller
{
    private const VERSION_OPTION  = 'tssg_works_roles_version';
    private const CURRENT_VERSION = '2.0.0';

    /**
     * Seconds the end-of-request pass may spend converging
     * reminders, across every account it noted. What it does not
     * reach is owed (SETTLE_OWED_OPTION) and finished by the tick.
     */
    private const SETTLE_BUDGET = 8;

    /**
     * Accounts whose settle pass did not finish, as user id =>
     * ['after' => cursor or null, 'stamp' => string]. The cursor is
     * where the walk stopped, [app slug, phase, id]: the app whose
     * settleRoleChange() the budget cut off and the cursor it
     * returned (the CRM's: 'projects' or 'tasks' with the last id
     * in the projects and tasks the account leads, else the
     * (scheduled_date, visit id) a role-restore visit walk reached,
     * nearest first); the apps before it finished. A cursor stored
     * before the apps existed has two elements and reads as the
     * first app's. Null means the pass never reached the account,
     * or ran before an update's catch-up, when no reminder work
     * runs. The tick resumes each (drainOwedSettles()) and takes it
     * off, or moves its cursor on, only while it still carries the
     * stamp the drain read, so a role changed again meanwhile keeps
     * its own entry. Every write is made under SETTLE_OWED_LOCK.
     * Not autoloaded: the tick reads it at most once a minute.
     */
    public const SETTLE_OWED_OPTION = 'tssg_works_role_settle_owed';

    private const SETTLE_OWED_LOCK      = 'tssg_works_role_settle_owed';
    private const SETTLE_OWED_LOCK_TTL  = 10;
    private const SETTLE_OWED_LOCK_WAIT = 5;

    /** @var array<int, true> accounts whose roles changed in this request */
    private static array $roleChanged = [];

    // -- Registration and sync

    public static function register(): void
    {
        register_activation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'run']
        );

        add_action('admin_init', [self::class, 'maybeSync']);
        add_filter('user_has_cap', [self::class, 'grantAdminCaps'], 10, 4);
        add_filter('editable_roles', [self::class, 'hideUnusableServicer']);

        // Noted before the strip, which removes the grants the note
        // looks for; the app grants settle last, once the roles are
        // final.
        foreach (['set_user_role', 'add_user_role', 'remove_user_role'] as $hook) {
            add_action($hook, [self::class, 'noteRoleChange'], 10, 3);
            add_action($hook, [self::class, 'stripFieldGrants'], 10, 1);
            add_action($hook, [self::class, 'settleAppGrants'], 10, 1);
        }

        add_action('deleted_user', [self::class, 'forgetDeletedUser'], 10, 1);
    }

    /**
     * An account deleted takes nothing of the business's with it.
     * WordPress deletes its roles with it and fires none of the role
     * hooks the settle pass hears, so the two things the pass would
     * have done are done here: a work mailbox it held waits for a new
     * holder with its password changed (TeamMail::departed(), SEC-151),
     * and the owner it was is forgotten, so its id given again to a
     * new account owns nothing (SEC-144).
     */
    public static function forgetDeletedUser(int $userId): void
    {
        if ($userId > 0 && Settings::int(SettingKeys::OWNER_USER_ID, 0) === $userId) {
            Settings::delete(SettingKeys::OWNER_USER_ID);
        }

        if (!class_exists(TeamMail::class)) {
            return;
        }

        try {
            TeamMail::departed($userId);
        } catch (\Throwable $e) {
            Log::debug('[RoleInstaller] mailbox of deleted user ' . $userId . ': ' . get_class($e) . ': ' . $e->getMessage());
        }
    }

    public static function run(): void
    {
        self::sync();
        update_option(self::VERSION_OPTION, self::CURRENT_VERSION);
    }

    /** Re-run the sync when the stored version is behind. */
    public static function maybeSync(): void
    {
        if (get_option(self::VERSION_OPTION) === self::CURRENT_VERSION) {
            return;
        }

        self::run();
    }

    /**
     * Define every tssg role with its capability bundle.
     * Existing roles are reconciled: every bundle cap is
     * granted, and only tssg caps that left the bundle are
     * removed. Non-tssg caps like read are never stripped, so
     * a bundle change lands on re-sync without touching
     * anything WordPress owns. The names follow (relabelRoles()).
     */
    public static function sync(): void
    {
        foreach (Access::ROLE_CAPS as $slug => $caps) {
            $role = get_role($slug);

            if (!$role) {
                add_role($slug, Access::ROLE_LABELS[$slug], array_fill_keys($caps, true));
                continue;
            }

            foreach ($caps as $cap) {
                $role->add_cap($cap);
            }

            foreach (Access::allCaps() as $cap) {
                if (!in_array($cap, $caps, true)) {
                    $role->remove_cap($cap);
                }
            }
        }

        $admin = get_role('administrator');
        if ($admin) {
            foreach (Access::allCaps() as $cap) {
                $admin->add_cap($cap);
            }
        }

        self::relabelRoles();
    }

    /**
     * Give each role the name ROLE_LABELS carries (ROLES.md,
     * Labels). add_role() returns null for a role that exists, so
     * sync() cannot relabel by itself: the stored name is set where
     * the Users screen reads it, and the roles option is written
     * back once when any differs. The 2.0.0 upgrade step calls it
     * too, for a site the version-gated sync has not reached.
     */
    public static function relabelRoles(): void
    {
        $roles   = wp_roles();
        $changed = false;

        foreach (Access::ROLE_LABELS as $slug => $label) {
            if (!isset($roles->roles[$slug]) || ($roles->roles[$slug]['name'] ?? '') === $label) {
                continue;
            }

            $roles->roles[$slug]['name'] = $label;
            $roles->role_names[$slug]    = $label;
            $changed                     = true;
        }

        if ($changed) {
            update_option($roles->role_key, $roles->roles);
        }
    }

    /**
     * Keep the Servicer out of WordPress's role pickers on a build
     * that cannot use it. The role rides FEATURE_TEAM (CALENDAR.md
     * Part 16) and its visits ride FEATURE_SERVICES, and the free
     * build carries neither, so a Servicer made there signs in to an
     * empty widget, an empty calendar and an empty feed, with no word
     * why. The role itself stays installed: sync() is not edition
     * aware, and Pro takes over the same roles. While any account
     * holds it, the pickers keep it, so a user's edit screen never
     * drops a role the user has.
     *
     * @param array<string, array> $roles
     * @return array<string, array>
     */
    public static function hideUnusableServicer(array $roles): array
    {
        if (!isset($roles[Access::ROLE_SERVICER]) || Access::carries(Access::FEATURE_TEAM)) {
            return $roles;
        }

        static $held = null;
        $held ??= get_users([
            'role'   => Access::ROLE_SERVICER,
            'number' => 1,
            'fields' => 'ID',
        ]) !== [];

        if (!$held) {
            unset($roles[Access::ROLE_SERVICER]);
        }

        return $roles;
    }

    // -- Grants

    /**
     * Drop every field grant a user holds after any role change.
     * The user is loaded fresh, since the object that changed the
     * role wrote its caps before the hook fired. remove_cap() fires
     * no role hook, so this never re-enters.
     */
    public static function stripFieldGrants(int $userId): void
    {
        $user = get_userdata($userId);

        if (!$user) {
            return;
        }

        foreach (Access::FIELD_GRANTS as $cap) {
            if (!empty($user->caps[$cap])) {
                $user->remove_cap($cap);
            }
        }
    }

    /**
     * Drop every app grant a user holds once no Works role is left
     * (ROLES.md, Keeping them). A tier change keeps them, since
     * moving someone up or down does not take them out of an app;
     * only an account that ends with no Works role at all, which is
     * what the Users screen or wp-cli do when they revoke access,
     * loses them. Read fresh, as stripFieldGrants() reads.
     */
    public static function settleAppGrants(int $userId): void
    {
        $user = get_userdata($userId);

        if (!$user || array_intersect((array) $user->roles, array_keys(Access::ROLE_LABELS)) !== []) {
            return;
        }

        foreach (Access::appGrants() as $cap) {
            if (!empty($user->caps[$cap])) {
                $user->remove_cap($cap);
            }
        }
    }

    /**
     * Runtime backstop: manage_options holders carry every tier
     * capability and every app grant regardless of stored role
     * state, and any tier carries the field floor beneath it.
     *
     * @param array<string, bool> $allcaps
     */
    public static function grantAdminCaps(array $allcaps, array $caps, array $args, $user): array
    {
        if (!empty($allcaps['manage_options'])) {
            foreach (array_merge(Access::allCaps(), Access::appGrants()) as $cap) {
                $allcaps[$cap] = true;
            }

            return $allcaps;
        }

        foreach (Access::allCaps() as $cap) {
            if ($cap !== Access::CAP_FIELD && !empty($allcaps[$cap])) {
                $allcaps[Access::CAP_FIELD] = true;
                break;
            }
        }

        return $allcaps;
    }

    // -- Role changes

    /**
     * Remember an account whose roles changed, for settleRoleChanges()
     * at the end of the request, when the change can touch Works
     * access: a role the hook names (the new role and each old one
     * on set_user_role, the role added or removed otherwise) carries
     * manage_options or a tier capability, or the account holds a
     * field grant or calendar feed state. Anything else (a new
     * subscriber, a store's customer role) leaves the account's
     * access, reminders and feed as they were, so it is not noted.
     *
     * The first account noted adds the shutdown hook at
     * PHP_INT_MAX - 1: after every other plugin's shutdown work, so
     * closing the response there cuts none of it off, and ahead of
     * the scheduler's tick (PHP_INT_MAX), so a reminder this request
     * cancels is not the one the tick sends.
     *
     * @param mixed $role     the role set, added or removed
     * @param mixed $oldRoles set_user_role's previous roles
     */
    public static function noteRoleChange(int $userId, $role = '', $oldRoles = []): void
    {
        if ($userId <= 0 || isset(self::$roleChanged[$userId])) {
            return;
        }

        $named = array_merge([(string) $role], is_array($oldRoles) ? array_map('strval', $oldRoles) : []);

        if (!self::rolesReachWorks($named)
            && !self::holdsFieldGrant($userId)
            && !CalendarService::hasFeedState($userId)
        ) {
            return;
        }

        if (self::$roleChanged === []) {
            add_action('shutdown', [self::class, 'settleRoleChanges'], PHP_INT_MAX - 1);
        }

        self::$roleChanged[$userId] = true;
    }

    /**
     * The end-of-request pass over every account noted. Only the
     * final capabilities count, so a role taken off and put back in
     * one request changes nothing. An account deleted meanwhile is
     * skipped: its feed answers 404 with no owner, and its meta went
     * with it.
     *
     * The response is closed first where the server allows it
     * (fastcgi_finish_request() on FPM, litespeed_finish_request()
     * on LiteSpeed), so the Team tab and the Users screen never wait
     * on the pass. Elsewhere (mod_php, CGI) the pass is kept small:
     * the projects and tasks the account leads are walked either way,
     * since a lead holds few with a reminder still to come; an account
     * left without field access has its visit reminders retired in
     * one UPDATE, and only a role given back walks its visits. All of
     * it, the feed included, stays within SETTLE_BUDGET. A removal
     * relies on the gates for a row queued after it; a restore has
     * nothing behind it, since the gates refuse a send and never
     * revive a row, so a walk the budget cut off, and an account the
     * pass never reached, is owed (SETTLE_OWED_OPTION) and finished
     * by the tick (drainOwedSettles()). One that finished takes any
     * earlier entry off.
     */
    public static function settleRoleChanges(): void
    {
        $userIds = array_keys(self::$roleChanged);
        self::$roleChanged = [];

        if ($userIds === []) {
            return;
        }

        self::finishResponse();

        $deadline = microtime(true) + self::SETTLE_BUDGET;
        $owe      = [];
        $settled  = [];

        // Before an update's catch-up no reminder work runs, on either
        // build (it would read the old schema); the tick does it once
        // the catch-up has.
        $deferred = !UpgradeRunner::isCurrent();

        foreach ($userIds as $userId) {
            if (microtime(true) >= $deadline) {
                $owe[$userId] = null;
                continue;
            }

            try {
                $after = self::settleUser($userId, $deadline);
            } catch (\Throwable $e) {
                // Shutdown has no one to tell; the tick runs the
                // whole pass for this account again.
                Log::debug('[RoleInstaller] role change for user ' . $userId . ': ' . $e->getMessage());
                $owe[$userId] = null;
                continue;
            }

            if ($after === null && !$deferred) {
                $settled[] = $userId;
            } else {
                $owe[$userId] = $after;
            }
        }

        self::recordOwedSettles($owe, $settled);
    }

    /**
     * Finish the settle passes a request could not, on the tick
     * (SchedulerRunner::tick(), within $deadline, once the update's
     * catch-up has run). An account owed with a cursor resumes its
     * walk after it; one never reached gets the whole pass. An
     * account deleted since, or one with a cursor that no longer has
     * field access (its removal's pass retired every row the walk
     * would have revived), is taken off. An empty list costs one
     * option read.
     *
     * @return int Accounts finished
     */
    public static function drainOwedSettles(float $deadline): int
    {
        if (!get_option(self::SETTLE_OWED_OPTION)) {
            return 0;
        }

        $done  = [];
        $moved = [];

        foreach (self::owedSettles() as $userId => $entry) {
            if (microtime(true) >= $deadline) {
                break;
            }

            try {
                $after = self::settleUser($userId, $deadline, $entry['after'], true);
            } catch (\Throwable $e) {
                Log::debug('[RoleInstaller] owed settle for user ' . $userId . ' failed: ' . $e->getMessage());
                continue;
            }

            if ($after === null) {
                $done[$userId] = $entry['stamp'];
            } else {
                $moved[$userId] = [$entry['stamp'], $after];
            }
        }

        self::settleOwed($done, $moved);

        if ($done) {
            Log::debug('[RoleInstaller] finished the role settle of ' . count($done) . ' owed account(s)');
        }

        return count($done);
    }

    /**
     * One account's settle: retire the feed of an account left
     * without field access, revoke its AI app connections once it
     * lost the core tier, then converge the reminders each installed
     * app addresses to it (settleRoleChange(), in app order; the
     * CRM's are the project and task reminders it gets as a lead,
     * then its visits' and its services'). Returns the cursor the
     * walk reached when $deadline cut it off, [app slug, phase, id],
     * or null when it finished, or had nothing to do. $resumed marks
     * the tick's resumption of a walk the pass started.
     *
     * @param array{0: string, 1: string, 2: int}|null $after
     * @return array{0: string, 1: string, 2: int}|null
     */
    private static function settleUser(int $userId, float $deadline, ?array $after = null, bool $resumed = false): ?array
    {
        if (!get_userdata($userId)) {
            return null;
        }

        $field = Access::isFieldUser($userId);

        if (!$field && CalendarService::hasFeedState($userId)) {
            CalendarService::retireFeed($userId);
        }

        // A person left without field access holds no work mailbox,
        // however the role went: on the Team tab, WordPress's Users
        // screen or wp-cli. Its password changes, so every device that
        // had it is signed out, and it waits for a new holder
        // (TeamMail::departed(); MAIL.md, Part 4; SEC-151). The Team
        // tab's own press has done it already, and this finds nothing.
        if (!$field && class_exists(TeamMail::class)) {
            TeamMail::departed($userId);
        }

        // A person who no longer holds the core tier keeps no AI app
        // connections: each one acted as them with it.
        if (!Access::isCrmUser($userId) && class_exists(GrantService::class)) {
            GrantService::revokeAllForUser($userId, 'access_removed');
        }

        if ($resumed && $after !== null && !$field) {
            return null;
        }

        if (!UpgradeRunner::isCurrent()) {
            return null;
        }

        // The apps before the cursor's finished on the pass that
        // owed it; the cursor's own resumes, and the rest start.
        $pending = $after === null ? null : $after[0];
        $cursor  = $after === null ? null : [$after[1], $after[2]];

        foreach (Apps::all() as $slug => $app) {
            if ($pending !== null && $slug !== $pending) {
                continue;
            }

            $reached = $app::settleRoleChange($userId, $deadline, $cursor, $resumed);

            if ($reached !== null) {
                return [$slug, (string) $reached[0], (int) $reached[1]];
            }

            $pending = null;
            $cursor  = null;
        }

        return null;
    }

    /**
     * Owe the accounts the pass did not finish, and take off the
     * entries of those it did. Nothing is written, and no lock taken,
     * when there is nothing to owe and nothing on the list.
     *
     * @param array<int, array{0: string, 1: string, 2: int}|null> $owe user id => cursor
     * @param int[] $settled
     */
    private static function recordOwedSettles(array $owe, array $settled): void
    {
        if ($owe === [] && ($settled === [] || !get_option(self::SETTLE_OWED_OPTION))) {
            return;
        }

        self::rewriteOwedSettles(static function (array $owed) use ($owe, $settled): array {
            foreach ($settled as $userId) {
                unset($owed[$userId]);
            }

            foreach ($owe as $userId => $after) {
                $owed[$userId] = ['after' => $after, 'stamp' => uniqid('', true)];
            }

            return $owed;
        });
    }

    /**
     * Write back a drain: take off each finished entry and move each
     * cut-off one to its new cursor, only while the entry still
     * carries the stamp the drain read.
     *
     * @param array<int, string> $done user id => stamp
     * @param array<int, array{0: string, 1: array{0: string, 1: string, 2: int}}> $moved user id => [stamp, cursor]
     */
    private static function settleOwed(array $done, array $moved): void
    {
        if ($done === [] && $moved === []) {
            return;
        }

        self::rewriteOwedSettles(static function (array $owed) use ($done, $moved): array {
            foreach ($done as $userId => $stamp) {
                if (($owed[$userId]['stamp'] ?? null) === $stamp) {
                    unset($owed[$userId]);
                }
            }

            foreach ($moved as $userId => [$stamp, $after]) {
                if (($owed[$userId]['stamp'] ?? null) === $stamp) {
                    $owed[$userId]['after'] = $after;
                }
            }

            return $owed;
        });
    }

    /**
     * Read-modify-write SETTLE_OWED_OPTION under its lock, from the
     * list as stored now. A busy lock leaves the list as it was: an
     * entry not owed is finished by the account's next role change,
     * and one not taken off is resumed again, which is harmless.
     *
     * @param callable(array<int, array{after: array{0: string, 1: string, 2: int}|null, stamp: string}>): array $change
     */
    private static function rewriteOwedSettles(callable $change): void
    {
        if (!Lock::acquire(self::SETTLE_OWED_LOCK, self::SETTLE_OWED_LOCK_TTL, self::SETTLE_OWED_LOCK_WAIT)) {
            Log::debug('[RoleInstaller] owed-settle lock busy; the list is left as it was');
            return;
        }

        try {
            $owed = $change(self::owedSettles());

            if ($owed) {
                update_option(self::SETTLE_OWED_OPTION, $owed, false);
            } else {
                delete_option(self::SETTLE_OWED_OPTION);
            }
        } finally {
            Lock::release(self::SETTLE_OWED_LOCK);
        }
    }

    /**
     * The owed list as stored now, not as this request first read
     * it (the pass and the tick each run for seconds), keeping only
     * well-formed entries. A two-element cursor was stored before
     * the apps existed and belongs to the first app's walk.
     *
     * @return array<int, array{after: array{0: string, 1: string, 2: int}|null, stamp: string}>
     */
    private static function owedSettles(): array
    {
        wp_cache_delete(self::SETTLE_OWED_OPTION, 'options');

        $missing = wp_cache_get('notoptions', 'options');
        if (is_array($missing) && isset($missing[self::SETTLE_OWED_OPTION])) {
            unset($missing[self::SETTLE_OWED_OPTION]);
            wp_cache_set('notoptions', $missing, 'options');
        }

        $stored = get_option(self::SETTLE_OWED_OPTION, []);
        $owed   = [];

        foreach (is_array($stored) ? $stored : [] as $userId => $entry) {
            $userId = (int) $userId;

            if ($userId <= 0 || !is_array($entry)) {
                continue;
            }

            $after = $entry['after'] ?? null;

            if (is_array($after) && count($after) === 2) {
                $after = [(string) array_key_first(Apps::all()), $after[0], $after[1]];
            }

            $after = is_array($after) && count($after) === 3
                ? [(string) $after[0], (string) $after[1], (int) $after[2]]
                : null;

            $owed[$userId] = ['after' => $after, 'stamp' => (string) ($entry['stamp'] ?? '')];
        }

        return $owed;
    }

    /**
     * Whether any of the roles carries manage_options or a tier
     * capability. A role that no longer exists carries nothing.
     *
     * @param string[] $slugs
     */
    private static function rolesReachWorks(array $slugs): bool
    {
        $caps = array_merge(['manage_options'], Access::allCaps());

        foreach (array_unique(array_filter($slugs)) as $slug) {
            $role = get_role($slug);

            if (!$role) {
                continue;
            }

            foreach ($caps as $cap) {
                if (!empty($role->capabilities[$cap])) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function holdsFieldGrant(int $userId): bool
    {
        $user = get_userdata($userId);

        if (!$user) {
            return false;
        }

        foreach (Access::FIELD_GRANTS as $cap) {
            if (!empty($user->caps[$cap])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Send the response before the pass, as SchedulerRunner does
     * before its tick (Response::finish()); calling it twice in a
     * request is harmless. Where the server cannot close it early
     * the pass runs before the response ends, kept small by its
     * set-based retire.
     */
    private static function finishResponse(): void
    {
        Response::finish();
    }
}
