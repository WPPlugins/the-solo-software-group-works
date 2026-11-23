<?php
// src/Repository/SettingsRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\Crypt;
use wpdb;

/**
 * Global settings key/value store.
 * Primary key = setting_key (string).
 *
 * Keys on the SettingKeys::SECRET_KEYS whitelist encrypt on
 * write and decrypt on read here, the single choke point every
 * read and write path shares, so the Settings facade and all
 * callers stay unaware of the at-rest format. A whitelisted
 * value that fails to decrypt reads as '' (host rotated salts
 * or a legacy plaintext row); the settings tab then shows an
 * empty field to re-enter.
 *
 * Writes also guard the mask. Until 3.0.0 a settings view drew a
 * stored secret as a stand-in, an underscore leader and the last
 * four characters, and an untouched field submitted it back; a page
 * drawn before the update can still do so, and writing it would
 * replace a working key with punctuation. A saved key is now drawn
 * as its last four in words (lastFour(), x-tssg.secret-input). The
 * guard belongs here rather than in a handler for the same reason
 * the codec does: every write path shares it.
 */
final class SettingsRepository
{
    private static ?wpdb $db = null;
    private static string $table = 'tssg_works_settings';

    private static function db(): wpdb
    {
        if (self::$db === null) {
            global $wpdb;
            self::$db = $wpdb;
        }
        return self::$db;
    }

    private static function table(): string
    {
        return self::db()->prefix . self::$table;
    }

    public static function get(string $key, $default = null)
    {
        $value = self::db()->get_var(self::db()->prepare(
            'SELECT setting_value FROM %i WHERE setting_key = %s',
            self::table(),
            $key
        ));

        return $value !== null
            ? self::decode($key, maybe_unserialize($value))
            : $default;
    }

    /**
     * Writes the value alone. An existing row keeps its type, category
     * and essential flag: a REPLACE deleted the row and wrote it back
     * with those at their defaults, undoing setWithMeta() on the next
     * ordinary save (review of 20 November 2026).
     */
    public static function set(string $key, $value): bool
    {
        if (self::isMasked($key, $value)) {
            return true;
        }

        $stored = maybe_serialize(self::encode($key, $value));

        return self::db()->query(self::db()->prepare(
            'INSERT INTO %i (setting_key, setting_value) VALUES (%s, %s) ON DUPLICATE KEY UPDATE setting_value = %s',
            self::table(),
            $key,
            $stored,
            $stored
        )) !== false;
    }

    /**
     * What a page may show of a stored secret: its last four
     * characters, so a person can tell which key is saved, and
     * nothing of a value too short to keep any of it back. The page
     * says "Saved, ends in 1234" (x-tssg.secret-input) and carries
     * no more than this (security pass 5, D7).
     */
    public static function lastFour(string $value): string
    {
        return strlen($value) > 4 ? substr($value, -4) : '';
    }

    /**
     * Whether a submitted value is a mask coming back unedited.
     * Only whitelisted keys can be masked, so an ordinary setting
     * that happens to look like one is written normally.
     */
    private static function isMasked(string $key, $value): bool
    {
        return is_string($value)
            && $value !== ''
            && in_array($key, SettingKeys::SECRET_KEYS, true)
            && str_starts_with($value, SettingKeys::SECRET_MASK_PREFIX);
    }

    public static function delete(string $key): bool
    {
        return self::db()->delete(self::table(), ['setting_key' => $key]) !== false;
    }

    /**
     * Check if a setting key exists in the table.
     * Distinguishes "row not present" from "row stored as
     * empty/0/null". Used for one-time auto-defaults.
     */
    public static function exists(string $key): bool
    {
        $count = (int) self::db()->get_var(self::db()->prepare(
            'SELECT COUNT(*) FROM %i WHERE setting_key = %s',
            self::table(),
            $key
        ));

        return $count > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $rows = self::db()->get_results(self::db()->prepare(
            'SELECT setting_key, setting_value FROM %i',
            self::table()
        ), ARRAY_A);

        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = self::decode(
                $row['setting_key'],
                maybe_unserialize($row['setting_value'])
            );
        }

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getByCategory(string $category): array
    {
        $rows = self::db()->get_results(self::db()->prepare(
            'SELECT setting_key, setting_value FROM %i WHERE category = %s',
            self::table(),
            $category
        ), ARRAY_A);

        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = self::decode(
                $row['setting_key'],
                maybe_unserialize($row['setting_value'])
            );
        }

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getEssential(): array
    {
        $rows = self::db()->get_results(self::db()->prepare(
            'SELECT setting_key, setting_value FROM %i WHERE is_essential = 1',
            self::table()
        ), ARRAY_A);

        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = self::decode(
                $row['setting_key'],
                maybe_unserialize($row['setting_value'])
            );
        }

        return $settings;
    }

    /**
     * Set with metadata (for programmatic creation).
     */
    public static function setWithMeta(
        string $key,
        $value,
        string $type = 'string',
        string $category = 'general',
        bool $isEssential = false
    ): bool {
        return self::db()->replace(self::table(), [
            'setting_key'   => $key,
            'setting_value' => maybe_serialize(self::encode($key, $value)),
            'setting_type'  => $type,
            'category'      => $category,
            'is_essential'  => $isEssential ? 1 : 0,
        ]) !== false;
    }

    // -- Secret codec

    private static function encode(string $key, $value)
    {
        if (is_string($value)
            && $value !== ''
            && in_array($key, SettingKeys::SECRET_KEYS, true)
        ) {
            return Crypt::encrypt($value);
        }

        return $value;
    }

    private static function decode(string $key, $value)
    {
        if (is_string($value)
            && $value !== ''
            && in_array($key, SettingKeys::SECRET_KEYS, true)
        ) {
            return Crypt::decrypt($value);
        }

        return $value;
    }
}
