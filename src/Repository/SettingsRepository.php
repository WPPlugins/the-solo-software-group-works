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
 * Writes also guard the mask. Settings views render a stand-in
 * rather than a stored secret, so an untouched field submits that
 * stand-in back; writing it would replace a working key with
 * punctuation. The guard belongs here rather than in a handler
 * for the same reason the codec does: every write path shares it.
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

    public static function set(string $key, $value): bool
    {
        if (self::isMasked($key, $value)) {
            return true;
        }

        return self::db()->replace(self::table(), [
            'setting_key'   => $key,
            'setting_value' => maybe_serialize(self::encode($key, $value)),
        ]) !== false;
    }

    /**
     * The display stand-in for a stored secret: fixed leader plus
     * the last four characters, so an operator can tell which key
     * is in the field without the field carrying it.
     */
    public static function mask(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return SettingKeys::SECRET_MASK_PREFIX
            . (strlen($value) > 4 ? substr($value, -4) : $value);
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
