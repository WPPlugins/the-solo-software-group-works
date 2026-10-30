<?php
// src/Repository/UserSettingsRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

/**
 * Per-user CRM settings stored in WordPress user_meta.
 *
 * All keys are prefixed 'tssg_user_' for isolation.
 * user_id defaults to current WP user on every method.
 */
final class UserSettingsRepository
{
    private const META_PREFIX = 'tssg_user_';

    private static function resolveUserId(?int $userId): int
    {
        return $userId ?: get_current_user_id();
    }

    public static function get(string $key, $default = null, ?int $userId = null)
    {
        $userId = self::resolveUserId($userId);
        if (!$userId) {
            return $default;
        }

        $value = get_user_meta($userId, self::META_PREFIX . $key, true);

        return $value === '' ? $default : $value;
    }

    public static function set(string $key, $value, ?int $userId = null): bool
    {
        $userId = self::resolveUserId($userId);
        if (!$userId) {
            return false;
        }

        $result = update_user_meta(
            $userId,
            self::META_PREFIX . $key,
            $value
        );

        // update_user_meta returns false when value is unchanged,
        // which is still a successful save from the caller's view.
        // Compared against the raw meta: get() reads a stored '' as
        // the default, so re-saving a blank field would fail.
        return $result !== false
            || $value === get_user_meta($userId, self::META_PREFIX . $key, true);
    }

    public static function delete(string $key, ?int $userId = null): bool
    {
        $userId = self::resolveUserId($userId);
        if (!$userId) {
            return false;
        }

        return delete_user_meta($userId, self::META_PREFIX . $key);
    }

    /**
     * All CRM-prefixed user meta as key -> value array.
     * Strips the tssg_user_ prefix from returned keys.
     */
    public static function all(?int $userId = null): array
    {
        $userId = self::resolveUserId($userId);
        if (!$userId) {
            return [];
        }

        $all       = get_user_meta($userId);
        $settings  = [];
        $prefixLen = strlen(self::META_PREFIX);

        foreach ($all as $metaKey => $metaValue) {
            if (!str_starts_with($metaKey, self::META_PREFIX)) {
                continue;
            }

            $key = substr($metaKey, $prefixLen);
            $val = is_array($metaValue) ? ($metaValue[0] ?? '') : $metaValue;
            $settings[$key] = maybe_unserialize($val);
        }

        return $settings;
    }

    /**
     * IDs of every user holding a non-empty value for a key.
     * Result sets are small by design (per-user CRM settings are
     * staff-only), so callers can hydrate values individually.
     *
     * @return int[]
     */
    public static function userIdsWithKey(string $key): array
    {
        $ids = get_users([
            'meta_key'     => self::META_PREFIX . $key,
            'meta_value'   => '',
            'meta_compare' => '!=',
            'fields'       => 'ID',
        ]);

        return array_map('intval', $ids);
    }

    /**
     * The one user holding exactly this value for a key, or 0.
     * For values that are unique by construction (a token's hash),
     * so the first match is the only one; callers still confirm it.
     */
    public static function userIdWithValue(string $key, string $value): int
    {
        if ($value === '') {
            return 0;
        }

        $ids = get_users([
            'meta_key'    => self::META_PREFIX . $key,
            'meta_value'  => $value,
            'number'      => 1,
            'fields'      => 'ID',
            'count_total' => false,
        ]);

        return $ids ? (int) $ids[0] : 0;
    }
}
