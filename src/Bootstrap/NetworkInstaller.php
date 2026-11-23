<?php
// src/Bootstrap/NetworkInstaller.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Network activation on a multisite. WordPress runs the activation
 * hooks once, on the site the network admin is standing on, so every
 * other site had no tables, no roles and no rewrite rules until
 * someone opened its admin, where UpgradeRunner and RoleInstaller
 * caught it up; until then its public pages and its scheduled work
 * read tables that were not there (review of 20 November 2026).
 *
 * This sets up each other site of the network as activation sets up
 * one: DatabaseInstaller and RoleInstaller, and the rewrite rules,
 * which are dropped rather than flushed because a flush inside
 * switch_to_blog() writes this request's rules into the other site;
 * WordPress builds them from that site's own settings on its next
 * request. SetupRedirect's flag is left to a site's own activation:
 * its owner did not activate anything, and SetupRedirect::intoApp()
 * still sends a Works Admin to the wizard from the app's own pages. A
 * site added to the network later is set up as it is created, and a
 * network deactivation drops every site's rules the way
 * RewriteManager flushes the one site's.
 *
 * A network of more than SITE_LIMIT sites sets up its first sites
 * here and the rest on their first admin visit, as every site was
 * before, so one activation request stays within its time.
 * uninstall.php walks every site the same way to remove the plugin.
 */
final class NetworkInstaller
{
    /** The most sites one network activation sets up itself. */
    private const SITE_LIMIT = 250;

    public static function register(): void
    {
        register_activation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'activate']
        );

        register_deactivation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'deactivate']
        );

        add_action('wp_initialize_site', [self::class, 'initializeSite'], 200);
    }

    public static function activate(bool $networkWide = false): void
    {
        foreach (self::otherSites($networkWide) as $siteId) {
            self::onSite($siteId, static fn () => self::setUpSite());
        }
    }

    public static function deactivate(bool $networkWide = false): void
    {
        foreach (self::otherSites($networkWide) as $siteId) {
            self::onSite($siteId, static fn () => delete_option('rewrite_rules'));
        }
    }

    /** A site created while the plugin is active for the whole network. */
    public static function initializeSite(\WP_Site $site): void
    {
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if (!is_plugin_active_for_network(plugin_basename(TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php'))) {
            return;
        }

        self::onSite((int) $site->blog_id, static fn () => self::setUpSite());
    }

    private static function setUpSite(): void
    {
        DatabaseInstaller::activate();
        RoleInstaller::run();
        delete_option('rewrite_rules');
    }

    /**
     * The network's sites other than this one, which the activation
     * hooks themselves set up; none unless the activation is for the
     * whole network.
     *
     * @return list<int>
     */
    private static function otherSites(bool $networkWide): array
    {
        if (!$networkWide || !is_multisite()) {
            return [];
        }

        $current = get_current_blog_id();
        $sites   = get_sites([
            'fields'     => 'ids',
            'number'     => self::SITE_LIMIT,
            'network_id' => get_current_network_id(),
        ]);

        return array_values(array_filter(
            array_map('intval', $sites),
            static fn (int $siteId): bool => $siteId !== $current
        ));
    }

    private static function onSite(int $siteId, callable $work): void
    {
        switch_to_blog($siteId);

        try {
            $work();
        } finally {
            restore_current_blog();
        }
    }
}
