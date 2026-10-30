<?php
// src/Utils/SystemReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Service\CalendarReconciler;

/**
 * Environment snapshot for diagnostics.
 *
 * summary() returns the cheap fields and is safe to call at render
 * time (the bug report modal shows them for transparency). collect()
 * adds the active-plugins list, which scans plugin headers, and is
 * meant for one-off use such as building a bug report email.
 *
 * All values are plain strings (or, for plugins, a list of strings).
 * Callers format for display; nothing here emits HTML.
 */
final class SystemReport
{
    /**
     * Cheap environment fields, label => value. No filesystem scan,
     * so this is safe on every admin page load.
     *
     * @return array<string, string>
     */
    public static function summary(): array
    {
        global $wpdb;

        $theme   = wp_get_theme();
        $dbInfo  = method_exists($wpdb, 'db_server_info')
            ? (string) $wpdb->db_server_info()
            : (string) $wpdb->db_version();

        $updateError = UpgradeRunner::errorLine();

        return [
            'Plugin version'   => defined('TSSG_WORKS_VERSION') ? TSSG_WORKS_VERSION : 'unknown',
            'Update error'     => $updateError !== '' ? $updateError : 'None',
            'Calendar drift'   => CalendarReconciler::driftLine(),
            'WordPress'        => get_bloginfo('version'),
            'PHP'              => PHP_VERSION,
            'Database'         => $dbInfo,
            'Active theme'     => trim($theme->get('Name') . ' ' . $theme->get('Version')),
            'Site URL'         => home_url('/'),
            'Admin email'      => (string) get_option('admin_email'),
            'Multisite'        => is_multisite() ? 'Yes' : 'No',
            'WP memory limit'  => defined('WP_MEMORY_LIMIT') ? (string) WP_MEMORY_LIMIT : 'unknown',
            'PHP memory limit' => (string) ini_get('memory_limit'),
            'Max upload size'  => size_format(wp_max_upload_size()),
            'Server'           => isset($_SERVER['SERVER_SOFTWARE'])
                ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE']))
                : 'unknown',
            'Locale'           => get_locale(),
            'Debug mode'       => (defined('WP_DEBUG') && WP_DEBUG) ? 'On' : 'Off',
        ];
    }

    /**
     * Full snapshot: the summary plus the active-plugins list.
     * The 'Active plugins' entry is an array of "Name (version)"
     * strings.
     *
     * @return array<string, string|string[]>
     */
    public static function collect(): array
    {
        return self::summary() + [
            'Active plugins' => self::activePlugins(),
        ];
    }

    /**
     * Active plugins as "Name (version)" strings. Loads the plugin
     * API on the front end, where it is not present by default.
     *
     * @return string[]
     */
    public static function activePlugins(): array
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all    = get_plugins();
        $active = (array) get_option('active_plugins', []);
        $list   = [];

        foreach ($active as $path) {
            $data    = $all[$path] ?? [];
            $name    = $data['Name'] ?? $path;
            $version = $data['Version'] ?? '';
            $list[]  = $version !== '' ? "{$name} ({$version})" : $name;
        }

        return $list;
    }
}
