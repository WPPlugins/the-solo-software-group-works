<?php
// src/Bootstrap/AppSwitch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Controllers\Admin\SettingsController;

/**
 * The explicit app switch (APPS.md, The active app, step 2). A
 * tile of the app grid links to the home page with the target
 * app's slug and a nonce; the request that carries them makes
 * that app the person's active one and lands on the clean home
 * URL. A GET that writes carries a nonce, as the Add New link
 * does (AbstractEditController::newRecordUrl()), and the nonce is
 * verified in the same function as the one read. Runs on
 * admin_init, so Apps::active() never sees the argument.
 *
 * A link from one app to another's Settings tab is the same switch
 * landing somewhere else (settingsTabUrl()): the Settings page draws
 * the active app's tabs alone, so Books naming the CRM's Billing tab
 * switches to the CRM on the way and lands on that tab's clean URL.
 * A person who may not enter the tab's app is not switched, and the
 * page they asked for opens as it would have.
 */
final class AppSwitch
{
    public const NONCE_ACTION = 'tssg_app_switch';
    public const QUERY_VAR    = 'tssg_app';

    private const HOME = 'tssg-works';

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'maybeSwitch']);
    }

    /** A grid tile's link: the home page carrying the switch argument and its nonce. */
    public static function url(string $slug): string
    {
        return add_query_arg(
            ['page' => self::HOME, self::QUERY_VAR => $slug, '_wpnonce' => wp_create_nonce(self::NONCE_ACTION)],
            admin_url('admin.php')
        );
    }

    /**
     * A link to an app's own Settings tab from anywhere: the Settings
     * page with the tab, carrying the switch argument and its nonce.
     * '' when no single app owns the tab, so a caller draws words
     * where it would have drawn a link.
     */
    public static function settingsTabUrl(string $tab): string
    {
        $tab   = sanitize_key($tab);
        $owner = Apps::ownerOfSettingsTab($tab);

        if ($owner === null) {
            return '';
        }

        return add_query_arg(
            ['page' => SettingsController::SLUG, 'tab' => $tab, self::QUERY_VAR => $owner, '_wpnonce' => wp_create_nonce(self::NONCE_ACTION)],
            admin_url('admin.php')
        );
    }

    /** The home page, where a grid tile's switch lands. */
    public static function homeUrl(): string
    {
        return admin_url('admin.php?page=' . self::HOME);
    }

    public static function maybeSwitch(): void
    {
        if (wp_doing_ajax() || !is_admin()) {
            return;
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), self::NONCE_ACTION)) {
            return;
        }

        $slug = sanitize_key(wp_unslash($_GET[self::QUERY_VAR] ?? ''));

        if ($slug === '' || !Apps::switchTo($slug)) {
            return;
        }

        // A switch that named one of the app's own Settings tabs lands
        // on that tab; every other switch lands on the home page.
        $page = sanitize_key(wp_unslash($_GET['page'] ?? ''));
        $tab  = sanitize_key(wp_unslash($_GET['tab'] ?? ''));

        if ($page === SettingsController::SLUG && Apps::ownerOfSettingsTab($tab) === $slug) {
            wp_safe_redirect(admin_url('admin.php?page=' . SettingsController::SLUG . '&tab=' . $tab));
            exit;
        }

        wp_safe_redirect(self::homeUrl());
        exit;
    }
}
