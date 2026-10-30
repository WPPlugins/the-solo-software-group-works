<?php
// uninstall.php
// Copyright (c) 2026 The Solo Software Group

/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Nothing is removed unless the site owner turned on "Delete
 * Everything on Uninstall" under Settings > System > Data. A CRM
 * holds years of client history, so the default is to leave every
 * table, setting, role, and uploaded file in place: deleting the
 * plugin folder and reinstalling later picks up where it left off.
 *
 * With the setting on, this drops the plugin's own tables, its
 * options and transients, the tssg roles and capabilities, the
 * field grants and app grants given to individual users, the
 * per-user preferences, and the uploads/tssg-works directory. The
 * WordPress media library entries that client files were attached
 * through are left alone; they belong to the site, not the plugin.
 *
 * WordPress loads this file on its own, without the plugin, so it
 * uses $wpdb directly and never touches the autoloader.
 *
 * Two editions exist (the wordpress.org plugin and Pro) and they
 * share these tables. Deleting the retired copy while the other is
 * active must remove nothing, whatever the setting says, so the
 * first check is for a sibling: the constant the active edition
 * defines, and any other active plugin whose main file is ours.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * True when the other edition is active on this site or network.
 */
function tssg_works_uninstall_sibling_active(): bool
{
    if (defined('TSSG_WORKS_VERSION')) {
        return true;
    }

    // Core's own lists of the plugins it is loading, as full paths
    // of files that exist: the ones active on this site, then the
    // network-activated ones on a multisite.
    $self   = plugin_basename(WP_UNINSTALL_PLUGIN);
    $active = wp_get_active_and_valid_plugins();

    if (is_multisite() && function_exists('wp_get_active_network_plugins')) {
        $active = array_merge($active, wp_get_active_network_plugins());
    }

    foreach ($active as $path) {
        if (plugin_basename($path) !== $self && basename($path) === 'tssg-works.php') {
            return true;
        }
    }

    return false;
}

if (tssg_works_uninstall_sibling_active()) {
    return;
}

/**
 * True when the owner opted in on this site.
 */
function tssg_works_uninstall_wanted(): bool
{
    global $wpdb;

    $table = $wpdb->prefix . 'tssg_works_settings';

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));

    if ($exists !== $table) {
        return false;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $value = $wpdb->get_var($wpdb->prepare(
        'SELECT setting_value FROM %i WHERE setting_key = %s',
        $table,
        'enable_delete_on_uninstall'
    ));

    return $value === '1';
}

/**
 * Remove everything the plugin created on the current site.
 */
function tssg_works_uninstall_site(): void
{
    global $wpdb;

    if (!tssg_works_uninstall_wanted()) {
        return;
    }

    // Tables, one prefix per module, composed the way
    // AbstractTable::tableName() composes them: the platform's own
    // tables (works) and each app's (crm, af), named here because
    // this file runs without the plugin; bin/build-release.sh fails
    // the release when an installed app's module is missing. Foreign
    // keys between them mean the order would matter otherwise;
    // dropping with checks off sidesteps it.
    foreach (['works', 'crm', 'af'] as $module) {
        $like = $wpdb->esc_like($wpdb->prefix . 'tssg_' . $module . '_') . '%';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));

        if (!$tables) {
            continue;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare('SET FOREIGN_KEY_CHECKS = %d', 0));
        foreach ($tables as $table) {
            // Names come from SHOW TABLES against our own prefixes,
            // and are bound as identifiers.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare('SET FOREIGN_KEY_CHECKS = %d', 1));
    }

    // Options and transients. Every option the plugin writes is
    // prefixed tssg_works_; every transient is prefixed tssg_.
    foreach ([
        $wpdb->esc_like('tssg_works_') . '%',
        $wpdb->esc_like('_transient_tssg_') . '%',
        $wpdb->esc_like('_transient_timeout_tssg_') . '%',
        $wpdb->esc_like('_site_transient_tssg_') . '%',
        $wpdb->esc_like('_site_transient_timeout_tssg_') . '%',
    ] as $pattern) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE option_name LIKE %s',
            $wpdb->options,
            $pattern
        ));
    }

    // Per-user preferences (tssg_user_* meta keys); the dismissal flags
    // DismissibleRegistry writes (tssg_user_dismissed_*) share the prefix.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query($wpdb->prepare(
        'DELETE FROM %i WHERE meta_key LIKE %s',
        $wpdb->usermeta,
        $wpdb->esc_like('tssg_user_') . '%'
    ));

    // Roles and the tier capabilities granted to administrators.
    foreach (['tssg_servicer', 'tssg_user', 'tssg_manager', 'tssg_admin'] as $role) {
        remove_role($role);
    }

    $caps  = ['tssg_works_field', 'tssg_works_core', 'tssg_works_features', 'tssg_works_tools', 'tssg_works_admin'];
    $admin = get_role('administrator');

    if ($admin) {
        foreach ($caps as $cap) {
            $admin->remove_cap($cap);
        }
    }

    // Field grants are per-user capabilities. They live in each
    // user's capabilities meta, which neither remove_role() nor the
    // tssg_user_ delete above reaches. The names are
    // Access::FIELD_GRANTS written out, because this file runs
    // without the plugin; bin/build-release.sh fails the release
    // when the two lists differ.
    foreach (['tssg_works_field_payments', 'tssg_works_field_signatures', 'tssg_works_field_pricing'] as $grant) {
        foreach (get_users(['capability' => $grant]) as $user) {
            $user->remove_cap($grant);
        }
    }

    // The app grants the same way: Access::GRANT_PREFIX_APP and each
    // app's slug written out. bin/build-release.sh fails the release
    // when an installed app's is missing here; one the install never
    // carried removes nothing.
    foreach (['tssg_works_app_crm', 'tssg_works_app_af'] as $grant) {
        foreach (get_users(['capability' => $grant]) as $user) {
            $user->remove_cap($grant);
        }
    }

    // The private-attachment marker on attachment posts. The key is
    // UploadProtection::MARKER_META written out, because this file
    // runs without the plugin; bin/build-release.sh fails the
    // release when the two differ.
    delete_post_meta_by_key('_tssg_private');

    // Uploaded files: private attachments, the compiled template
    // cache, and import scratch space all live under one directory.
    $uploads = wp_upload_dir();
    $dir     = trailingslashit($uploads['basedir']) . 'tssg-works';

    if (is_dir($dir)) {
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (WP_Filesystem()) {
            global $wp_filesystem;
            $wp_filesystem->rmdir($dir, true);
        }
    }

    wp_cache_flush();
}

if (is_multisite()) {
    $tssg_works_site_ids = get_sites(['fields' => 'ids', 'number' => 0]);

    foreach ($tssg_works_site_ids as $tssg_works_site_id) {
        switch_to_blog($tssg_works_site_id);
        tssg_works_uninstall_site();
        restore_current_blog();
    }
} else {
    tssg_works_uninstall_site();
}
