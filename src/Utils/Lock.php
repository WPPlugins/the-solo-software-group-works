<?php
// src/Utils/Lock.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\UpgradeRunner;

/**
 * Reusable non-blocking process lock.
 *
 * Primary path is a MySQL named lock (GET_LOCK), which is
 * session-scoped and auto-releases if the PHP process dies. When
 * the database does not support it the lock falls back to an
 * option-based compare-and-set with a TTL, which bounds a dead
 * holder. add_option is atomic on the option name, so two racing
 * acquirers cannot both create it.
 *
 * acquire() does not wait by default: a worker that cannot get the
 * lock has nothing to gain by queueing behind one already doing
 * the work. Callers that must not drop their turn pass a wait,
 * which blocks in the database on the primary path and polls on
 * the fallback, and gives up rather than hanging once it expires.
 *
 * Keep release() in a finally. A rare overlap is still safe for
 * the queue worker because each queue row is dispatch-once via
 * its atomic lease.
 */
final class Lock
{
    /** Poll interval while waiting on the option fallback. */
    private const POLL_SECONDS = 1;

    /**
     * Names that releases before 1.1.0 also take, under their own
     * key format (legacyKey()), and that acquire() takes in that
     * format as well during the update window (holdLegacy()). Only
     * the tick needs it: its tasks read and then write with no lock
     * of their own. Remove in 1.2.
     */
    private const LEGACY_NAMES = ['tssg_works_tick'];

    /** @var array<string, string> name => 'mysql'|'option' */
    private static array $modes = [];

    /** @var array<string, true> names whose pre-1.1.0 key this request holds */
    private static array $legacy = [];

    /**
     * @param int $waitSeconds seconds to wait for a held lock.
     *                         Zero returns immediately.
     */
    public static function acquire(string $name, int $ttl, int $waitSeconds = 0): bool
    {
        global $wpdb;

        $wait = max(0, $waitSeconds);
        $key  = self::key($name);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks have no WordPress API; prepared
        $r    = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $wait));

        if ($r === '1') {
            self::$modes[$name] = 'mysql';

            if (!self::holdLegacy($name)) {
                self::release($name);
                return false; // a pre-1.1.0 process holds it under the old key
            }

            return true;
        }
        if ($r === '0') {
            return false; // held by another session for the whole wait
        }
        // $r === null: GET_LOCK unsupported or errored. Fall back.

        return self::acquireOption($name, $ttl, $wait);
    }

    /**
     * Option-based compare-and-set fallback. add_option is atomic
     * on the option name, so two racing acquirers cannot both
     * create it; a holder past its TTL is treated as dead and
     * stolen. Waiting polls, since an option cannot block.
     */
    private static function acquireOption(string $name, int $ttl, int $waitSeconds): bool
    {
        $opt      = self::optName($name);
        $deadline = time() + $waitSeconds;

        while (true) {
            if (add_option($opt, time() + $ttl, '', 'no')) {
                self::$modes[$name] = 'option';
                return true;
            }

            $expires = (int) get_option($opt, 0);
            if ($expires < time()) {            // stale holder, steal it
                update_option($opt, time() + $ttl, 'no');
                self::$modes[$name] = 'option';
                return true;
            }

            if (time() >= $deadline) {
                return false;
            }

            sleep(self::POLL_SECONDS);
        }
    }

    public static function release(string $name): void
    {
        $mode = self::$modes[$name] ?? null;

        if ($mode === 'mysql') {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks have no WordPress API; prepared
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::key($name)));

            if (isset(self::$legacy[$name])) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks have no WordPress API; prepared
                $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::legacyKey($name)));
                unset(self::$legacy[$name]);
            }
        } elseif ($mode === 'option') {
            delete_option(self::optName($name));
        }

        unset(self::$modes[$name]);
    }

    /**
     * GET_LOCK names are server-global and need no privilege, so the
     * name is keyed with the site's auth salt as well as its
     * database and table prefix: another tenant on a shared MySQL
     * server cannot work out a name to hold (and stall the booking
     * lock, say), and two installs sharing a database under
     * different prefixes no longer share a lock. An HMAC keeps it 37
     * characters, under MySQL's 64. Every caller runs at init or
     * later, once wp_salt() is loaded. The option fallback's name
     * (optName()) is per site already and stays as it was.
     */
    private static function key(string $name): string
    {
        global $wpdb;
        return 'tssg_' . hash_hmac('md5', $wpdb->dbname . '|' . $wpdb->prefix . '|' . $name, wp_salt('auth'));
    }

    /**
     * The update window: key() changed at 1.1.0, so a process of the
     * release before it still running across the update (a tick
     * that started before the files were swapped) holds its lock
     * under the old key and would not exclude one taken under the
     * new key. While the window lasts, a LEGACY_NAMES lock is also
     * taken under the old key, without waiting, and a lock found
     * held there is given up.
     *
     * The window is open while the UpgradeRunner in memory predates
     * 1.1.0 (the update's own request, or any older request that
     * reaches this file after the swap) and for
     * UpgradeRunner::LEGACY_LOCK_WINDOW seconds after the catch-up
     * that crossed from below 1.1.0 (legacyLockWindow()). The option
     * fallback's name never changed, so it needs nothing. Remove in
     * 1.2.
     */
    private static function holdLegacy(string $name): bool
    {
        if (!in_array($name, self::LEGACY_NAMES, true)) {
            return true;
        }

        if (method_exists(UpgradeRunner::class, 'legacyLockWindow') && !UpgradeRunner::legacyLockWindow()) {
            return true;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks have no WordPress API; prepared
        $r = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', self::legacyKey($name), 0));

        if ($r === '1') {
            self::$legacy[$name] = true;
            return true;
        }

        return $r !== '0';
    }

    /** The key before 1.1.0: the database and the name, unsalted. */
    private static function legacyKey(string $name): string
    {
        global $wpdb;
        return 'tssg_' . md5($wpdb->dbname . '|' . $name);
    }

    private static function optName(string $name): string
    {
        return 'tssg_works_lock_' . $name;
    }
}
