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
 *
 * A move stages several files at once, one to a card, and reads
 * one at a time (MOVE.md, The loop): its state is created without
 * the active marker, takes it while a card is being read
 * (activate()) and gives it back when the reading ends (rest()),
 * with the state kept for the reading that follows.
 */
final class ImportContext
{
    /** Option-name prefix of a run's state; CleanupImportFiles purges by it. */
    public const STATE_PREFIX   = 'tssg_works_import_state_';
    private const ACTIVE_OPTION = 'tssg_works_import_active';
    private const TTL           = 86400;

    // -- Run state ----------------------------------------------------------

    /**
     * Persist a new import run and mark it active, unless the
     * caller keeps the marker for later. Returns the run token.
     */
    public static function createState(array $state, bool $active = true): string
    {
        $token = Crypt::urlToken();

        $state['created'] = time();
        $state['touched'] = time();
        $state['user_id'] = get_current_user_id();
        update_option(self::STATE_PREFIX . $token, $state, false);

        if ($active) {
            update_option(self::ACTIVE_OPTION, $token, false);
        }

        return $token;
    }

    /** Mark a run as the one that is running. */
    public static function activate(string $token): void
    {
        update_option(self::ACTIVE_OPTION, $token, false);
    }

    /**
     * Give the active marker back with the run's state kept, so
     * another run may start and this one may be read again.
     */
    public static function rest(string $token): void
    {
        if (get_option(self::ACTIVE_OPTION) === $token) {
            delete_option(self::ACTIVE_OPTION);
        }
    }

    /**
     * Read a run's state, or null when missing or expired.
     * Expired state is cleared on read, whoever reads it: the hourly
     * cleanup reads every state with no user signed in, and until
     * pass 5 of the security review the owner was asked first, so it
     * cleared none it did not own, which was all of them.
     */
    public static function readState(string $token): ?array
    {
        $state = get_option(self::STATE_PREFIX . $token, null);

        if (!is_array($state)) {
            return null;
        }

        if ((time() - (int) ($state['created'] ?? 0)) > self::TTL) {
            self::clearState($token);
            return null;
        }

        if (!self::ownedByCurrentUser($state)) {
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
     * The token of every run that has state, live or expired:
     * CleanupImportFiles reads each to purge what a crashed run left,
     * and statesOf() to find what one person still has waiting.
     *
     * @return list<string>
     */
    public static function tokens(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $names = $wpdb->get_col($wpdb->prepare(
            'SELECT option_name FROM %i WHERE option_name LIKE %s',
            $wpdb->options,
            $wpdb->esc_like(self::STATE_PREFIX) . '%'
        ));

        return array_map(
            static fn($name): string => substr((string) $name, strlen(self::STATE_PREFIX)),
            (array) $names
        );
    }

    /**
     * The runs a person staged and has not cleared, token => state,
     * oldest first: what a page draws again after a reload, since a
     * staged file outlives the page it was dropped on by a day. Only
     * the person's own, and only what has not expired. Nothing is
     * cleared here: this is read by a page on GET, which writes
     * nothing, and the hourly cleanup takes what has expired.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function statesOf(int $userId): array
    {
        $states = [];

        if ($userId <= 0) {
            return $states;
        }

        foreach (self::tokens() as $token) {
            $state = get_option(self::STATE_PREFIX . $token, null);

            if (is_array($state)
                && (int) ($state['user_id'] ?? 0) === $userId
                && (time() - (int) ($state['created'] ?? 0)) <= self::TTL
            ) {
                $states[$token] = $state;
            }
        }

        uasort($states, static fn(array $a, array $b): int => (int) ($a['created'] ?? 0) <=> (int) ($b['created'] ?? 0));

        return $states;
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

        // Read directly, as idle() does: a run another operator owns is
        // still a run. Through readState() it answered null for anyone
        // but its owner and the marker was deleted, so a second admin's
        // file was read beside the first (security pass 5, R4 P13).
        $state = get_option(self::STATE_PREFIX . $token, null);
        if (!is_array($state) || (time() - (int) ($state['created'] ?? 0)) > self::TTL) {
            delete_option(self::ACTIVE_OPTION);
            return null;
        }

        return $token;
    }
}
