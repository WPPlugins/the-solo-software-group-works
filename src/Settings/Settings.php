<?php
// src/Settings/Settings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Settings;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\SettingsRepository;
use TSSG\Works\Settings\SettingKeys;

/**
 * Settings facade: typed, convenient access to global settings.
 *
 * All access goes through the static SettingsRepository.
 * Provides typed getters with fallbacks and constants via SettingKeys.
 */
final class Settings
{
    /**
     * Raw get
     */
    public static function get(string $key, $default = null)
    {
        return SettingsRepository::get($key, $default);
    }

    /**
     * Raw set
     */
    public static function set(string $key, $value): bool
    {
        return SettingsRepository::set($key, $value);
    }

    /**
     * Raw delete
     */
    public static function delete(string $key): bool
    {
        return SettingsRepository::delete($key);
    }

    /**
     * Whether a setting row is present in the table.
     * Distinguishes "row not present" from "row stored as empty
     * string / 0 / null".
     */
    public static function exists(string $key): bool
    {
        return SettingsRepository::exists($key);
    }

    /**
     * Get all settings
     */
    public static function all(): array
    {
        return SettingsRepository::all();
    }
    
    /**
     * Admin URL for a Settings tab, optionally deep-linked to a
     * section anchor. Anchor is concatenated after admin_url() so
     * the query string stays intact; output with esc_url().
     */
    public static function sectionUrl(string $tab = '', string $anchor = ''): string
    {
        $url = admin_url('admin.php?page=tssg-settings');

        if ($tab !== '') {
            $url .= '&tab=' . rawurlencode($tab);
        }

        if ($anchor !== '') {
            $url .= '#' . ltrim($anchor, '#');
        }

        return $url;
    }

    // Typed getters (with fallbacks)
    
    public static function string(string $key, string $default = ''): string
    {
        return (string) self::get($key, $default);
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function float(string $key, float $default = 0.0): float
    {
        return (float) self::get($key, $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, $default);
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function json(string $key, array $default = []): array
    {
        $value = self::get($key);
        if ($value === null) return $default;
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : $default;
    }

    // Convenience methods (with fallbacks)
    
    public static function defaultCountry(): string
    {
        return self::string(SettingKeys::DEFAULT_COUNTRY);
    }
    
    public static function defaultCurrency(): string
    {
        return self::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
    }

    public static function companyName(): string
    {
        return self::string(SettingKeys::COMPANY_NAME);
    }

    /**
     * The site title as plain text. WordPress stores it with its
     * entities encoded ("Smith &amp; Sons"), and every output here
     * escapes once, so a caller that shows, sends or saves the title
     * reads it through this.
     */
    public static function siteTitle(): string
    {
        return wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    /**
     * Legal entity name for the authorization line of signed
     * documents. Falls back to the company name when unset.
     */
    public static function companyLegalName(): string
    {
        $legal = self::string(SettingKeys::COMPANY_LEGAL_NAME);
        return $legal !== '' ? $legal : self::companyName();
    }

    /**
     * Build the admin's company address as a formatted string.
     * Used on invoices, proposals, receipts, and other documents.
     */
    public static function companyAddress(): string
    {
        $parts = array_filter([
            self::string(SettingKeys::COMPANY_STREET),
            self::string(SettingKeys::COMPANY_STREET_2),
            self::string(SettingKeys::COMPANY_CITY),
            self::string(SettingKeys::COMPANY_STATE),
            self::string(SettingKeys::COMPANY_ZIP),
        ]);

        return implode(', ', $parts);
    }
}
