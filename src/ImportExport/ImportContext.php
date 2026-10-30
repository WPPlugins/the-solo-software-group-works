<?php
// src/ImportExport/ImportContext.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Crypt;

/**
 * Import run state.
 *
 * Notification suppression during a run lives in
 * NotificationSuppression, which the assistant needs for the same
 * reason on a different path; this class holds run state only.
 *
 * Run state lives in one non-autoloaded option per import token
 * (file path, mapping, options, offset, counters, created ids),
 * plus a single active-token marker enforcing one import per
 * site. State expires after 24 hours; CleanupImportFiles purges
 * anything a crashed run left behind.
 *
 * Every write stamps touched, so a run that stops writing is
 * distinguishable from a live one: stage releases idle runs
 * instead of blocking new imports for the state TTL.
 */
final class ImportContext
{
    /** Option-name prefix of a run's state; CleanupImportFiles purges by it. */
    public const STATE_PREFIX   = 'tssg_works_import_state_';
    private const ACTIVE_OPTION = 'tssg_works_import_active';
    private const TTL           = 86400;

    // -- Run state ----------------------------------------------------------

    /**
     * Persist a new import run and mark it active.
     * Returns the run token.
     */
    public static function createState(array $state): string
    {
        $token = Crypt::urlToken();

        $state['created'] = time();
        $state['touched'] = time();
        $state['user_id'] = get_current_user_id();
        update_option(self::STATE_PREFIX . $token, $state, false);
        update_option(self::ACTIVE_OPTION, $token, false);

        return $token;
    }

    /**
     * Read a run's state, or null when missing or expired.
     * Expired state is cleared on read.
     */
    public static function readState(string $token): ?array
    {
        $state = get_option(self::STATE_PREFIX . $token, null);

        if (!is_array($state)) {
            return null;
        }

        if (!self::ownedByCurrentUser($state)) {
            return null;
        }

        if ((time() - (int) ($state['created'] ?? 0)) > self::TTL) {
            self::clearState($token);
            return null;
        }

        return $state;
    }

    /**
     * Whether the current user owns this run.
     *
     * A run token resolves a run from the request alone, so
     * without this any operator holding the CAP_ADMIN import gate
     * could read another's staged rows and error report by
     * pasting their token. Runs created before this shipped carry
     * no owner and stay readable, so an import in flight during
     * an update is not orphaned.
     */
    private static function ownedByCurrentUser(array $state): bool
    {
        $owner = (int) ($state['user_id'] ?? 0);

        if ($owner === 0) {
            return true;
        }

        return $owner === get_current_user_id();
    }

    public static function writeState(string $token, array $state): void
    {
        $state['touched'] = time();
        update_option(self::STATE_PREFIX . $token, $state, false);
    }

    /**
     * Whether a run is safe to release. Chunks stamp touched
     * every few seconds, so a run past the idle window was
     * abandoned (closed tab, dead browser), not concurrent; a
     * completed run is idle by definition, since only the
     * summary's report and welcome actions still read it.
     */
    public static function idle(string $token, int $window = 120): bool
    {
        // Reads the option directly rather than through readState:
        // releasing an abandoned run is exactly the cross-operator
        // case, and the answer is a timestamp comparison that
        // discloses nothing about the run's contents.
        $state = get_option(self::STATE_PREFIX . $token, null);

        if (!is_array($state) || !empty($state['done'])) {
            return true;
        }

        $last = (int) ($state['touched'] ?? $state['created'] ?? 0);

        return (time() - $last) > $window;
    }

    /**
     * Remove a run's state. Clears the active marker when it
     * points at this token.
     */
    public static function clearState(string $token): void
    {
        delete_option(self::STATE_PREFIX . $token);

        if (get_option(self::ACTIVE_OPTION) === $token) {
            delete_option(self::ACTIVE_OPTION);
        }
    }

    /**
     * The active run token, or null when none. A stale marker
     * whose state has expired is treated as no active run.
     */
    public static function activeToken(): ?string
    {
        $token = get_option(self::ACTIVE_OPTION, '');

        if (!is_string($token) || $token === '') {
            return null;
        }

        if (self::readState($token) === null) {
            delete_option(self::ACTIVE_OPTION);
            return null;
        }

        return $token;
    }
}
