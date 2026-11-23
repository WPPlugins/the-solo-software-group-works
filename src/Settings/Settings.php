<?php
// src/Settings/Settings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Settings;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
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
    /** @var array<string, mixed> key => the stored value kept() read this request, null for no row */
    private static array $kept = [];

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
        self::$kept = [];

        return SettingsRepository::set($key, $value);
    }

    /**
     * Raw delete
     */
    public static function delete(string $key): bool
    {
        self::$kept = [];

        return SettingsRepository::delete($key);
    }

    /**
     * A display preference, read once and kept for the request. A
     * page of figures asks for the number format and the currency
     * position once a cell, and every plain read is a query: a
     * report of six thousand open invoices made thirty-seven
     * thousand of them. Any setting this request writes drops what
     * was kept, so a save that changes the format answers in the new
     * one, and another request's write is seen by the next request,
     * which is all a display preference needs. Not for a value code
     * acts on (a cursor, a switch, a counter): those read the row.
     */
    public static function kept(string $key, string $default = ''): string
    {
        if (!array_key_exists($key, self::$kept)) {
            self::$kept[$key] = self::get($key);
        }

        return self::$kept[$key] === null ? $default : (string) self::$kept[$key];
    }

    /**
     * The sentence of the first app that holds a setting fixed, or
     * null while none does (AbstractApp::heldSettings()). The
     * settings save refuses a held key with it, and a field drawn
     * for the key shows it in place of the control. Asked per key,
     * so an app's own answer may read a setting.
     */
    public static function heldBy(string $key): ?string
    {
        foreach (Apps::all() as $app) {
            $holder = $app::heldSettings()[$key] ?? '';

            if ($holder === '' || !is_callable($holder)) {
                continue;
            }

            $sentence = $holder($key);

            if (is_string($sentence) && $sentence !== '') {
                return $sentence;
            }
        }

        return null;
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
     * How long the cleanup leaves an abandoned draft, in the words a
     * draft's page says it in: "a day", "3 days", "12 hours". Read
     * from Draft retention (SettingKeys::DRAFT_RETENTION_HOURS), so a
     * page never promises a day on a site that keeps drafts a week.
     */
    public static function draftWindow(): string
    {
        $hours = max(1, self::int(SettingKeys::DRAFT_RETENTION_HOURS, 24));

        if ($hours % 24 === 0) {
            $days = intdiv($hours, 24);

            return $days === 1 ? 'a day' : $days . ' days';
        }

        return $hours === 1 ? 'an hour' : $hours . ' hours';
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
