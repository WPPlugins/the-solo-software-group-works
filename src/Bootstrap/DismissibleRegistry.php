<?php
// src/Bootstrap/DismissibleRegistry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * Registry of one-shot dismissible UI elements.
 *
 * Static registry mirroring HeaderRegistry. Code paths that
 * want to suppress a notice/banner/modal/wizard step on a
 * per-user basis register a key here once at init, then call
 * isDismissed/dismiss to read or persist state.
 *
 * Storage: WP user meta. Key format `tssg_user_dismissed_{key}`.
 * Stored as the plugin version the dismissal was made under
 * (older rows hold 1); every reader but dismissedUnder() only
 * asks whether it is set.
 *
 * Usage:
 *   DismissibleRegistry::register('spam_guide');
 *   if (DismissibleRegistry::isDismissed('spam_guide')) { ... }
 *   DismissibleRegistry::dismiss('spam_guide');
 *
 * The shared DismissHandler AJAX action validates against
 * isRegistered() and rejects unknown keys, so an attacker
 * cannot dump arbitrary meta keys into a user record.
 */
final class DismissibleRegistry
{
    /**
     * Core's keys, registered at plugin init with each installed
     * app's dismissibles() (registerDefaults()).
     *
     * A new core element's key goes here, an app's in its
     * dismissibles(). The blade markup just needs the matching
     * data-dismissible-key attribute.
     */
    private const DEFAULT_KEYS = [
        'spam_guide',
        'setup_checklist',
        'whats_new',
        'profile_pointer',
    ];

    /** @var array<string,bool> registered keys */
    private static array $keys = [];

    public static function register(string $key): void
    {
        $key = sanitize_key($key);
        if ($key === '') {
            return;
        }
        self::$keys[$key] = true;
    }

    public static function isRegistered(string $key): bool
    {
        return isset(self::$keys[sanitize_key($key)]);
    }

    public static function isDismissed(
        string $key,
        ?int $userId = null
    ): bool {
        $userId = $userId ?? get_current_user_id();
        if (!$userId) {
            return false;
        }

        return (bool) get_user_meta(
            $userId,
            self::metaKey($key),
            true
        );
    }

    public static function dismiss(
        string $key,
        ?int $userId = null
    ): void {
        $userId = $userId ?? get_current_user_id();
        if (!$userId) {
            return;
        }

        update_user_meta(
            $userId,
            self::metaKey($key),
            TSSG_WORKS_VERSION
        );
    }

    /**
     * The plugin version a dismissal was made under, '' when the
     * element was never dismissed and '1' for one made before the
     * version was recorded. What a per-version element reads.
     */
    public static function dismissedUnder(string $key, ?int $userId = null): string
    {
        $userId = $userId ?? get_current_user_id();
        if (!$userId) {
            return '';
        }

        return (string) get_user_meta($userId, self::metaKey($key), true);
    }

    public static function undismiss(
        string $key,
        ?int $userId = null
    ): void {
        $userId = $userId ?? get_current_user_id();
        if (!$userId) {
            return;
        }

        delete_user_meta(
            $userId,
            self::metaKey($key)
        );
    }

    /**
     * Register the shipped defaults, core's and each installed
     * app's. Called from plugin init.
     */
    public static function registerDefaults(): void
    {
        foreach (Apps::merged('dismissibles', self::DEFAULT_KEYS) as $key) {
            self::register($key);
        }
    }

    private static function metaKey(string $key): string
    {
        return 'tssg_user_dismissed_' . sanitize_key($key);
    }
}
