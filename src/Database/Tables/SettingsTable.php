<?php
// src/Database/Tables/SettingsTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/** Key-value settings store. PK is setting_key, no auto-increment id. */
final class SettingsTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'settings'; }

    protected function schema(): string
    {
        return "
            setting_key      VARCHAR(100) NOT NULL,
            setting_value    LONGTEXT NOT NULL,
            setting_type     VARCHAR(20) NOT NULL DEFAULT 'string',
            category         VARCHAR(50) NOT NULL DEFAULT 'general',
            is_essential     TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (setting_key),
            INDEX idx_category (category)";
    }

    protected function afterCreate(\wpdb $wpdb, string $table): void
    {
        $this->seedEssentialDefaults($wpdb, $table);
    }

    /**
     * Best-guess grouping style from the site locale, used only as
     * the seeded default. Comma-decimal covers most of Europe and
     * Latin America; the apostrophe and space styles are narrow
     * enough that the owner picks them in Settings.
     */
    private function localeNumberFormat(): string
    {
        $locale = strtolower((string) get_locale());
        $lang   = substr($locale, 0, 2);

        if (str_starts_with($locale, 'de_ch') || str_starts_with($locale, 'it_ch')) {
            return 'apos_dot';
        }

        if (in_array($lang, ['fr', 'ru', 'uk', 'pl', 'cs', 'sv', 'nb', 'fi', 'lv'], true)) {
            return 'space_comma';
        }

        if (in_array($lang, [
            'de', 'es', 'it', 'pt', 'nl', 'da', 'tr', 'id', 'ro', 'el', 'vi',
        ], true)) {
            return 'dot_comma';
        }

        return 'comma_dot';
    }

    /**
     * Symbol placement guess from the site locale, seeded default
     * only. Most of continental Europe writes the symbol after the
     * number with a space; English-speaking and Asian locales lead
     * with it.
     */
    private function localeCurrencyPosition(): string
    {
        $lang = substr(strtolower((string) get_locale()), 0, 2);

        return in_array($lang, [
            'de', 'fr', 'es', 'it', 'pt', 'nl', 'da', 'sv', 'nb', 'fi',
            'pl', 'cs', 'ru', 'uk', 'tr', 'ro', 'el', 'lv',
        ], true) ? 'after_space' : 'before';
    }

    private function seedEssentialDefaults(\wpdb $wpdb, string $table): void
    {
        $essential = [
            'setup_completed' => [
                'value' => '0',
                'type' => 'boolean',
                'category' => 'system',
                'is_essential' => 0,
            ],
            'default_country' => [
                'value' => 'US',
                'type' => 'string',
                'category' => 'company',
                'is_essential' => 1,
            ],
            'default_currency' => [
                'value' => 'USD',
                'type' => 'string',
                'category' => 'billing',
                'is_essential' => 1,
            ],
            'number_format' => [
                'value' => $this->localeNumberFormat(),
                'type' => 'string',
                'category' => 'billing',
                'is_essential' => 1,
            ],
            'currency_position' => [
                'value' => $this->localeCurrencyPosition(),
                'type' => 'string',
                'category' => 'billing',
                'is_essential' => 1,
            ],
            // Include Tax defaults on (TOTALS.md, Tax gating). Seeded so
            // the row the screens and the totals both read exists from
            // the first request; an owner who turns it off keeps the 0.
            'tax_enabled' => [
                'value' => '1',
                'type' => 'boolean',
                'category' => 'billing',
                'is_essential' => 1,
            ],
        ];

        foreach ($essential as $key => $data) {
            // The table name is this class's own constant.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery
            $exists = $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE setting_key = %s',
                $table,
                $key
            ));
            // phpcs:enable

            if (!$exists) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- seeding the plugin's own settings table on install
                $wpdb->insert($table, [
                    'setting_key'   => $key,
                    'setting_value' => $data['value'],
                    'setting_type'  => $data['type'],
                    'category'      => $data['category'],
                    'is_essential'  => $data['is_essential'],
                ]);
            }
        }
    }
}
