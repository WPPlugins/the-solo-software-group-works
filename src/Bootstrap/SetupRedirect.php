<?php
// src/Bootstrap/SetupRedirect.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * One-shot redirect into the install wizard after activation, and
 * the nudge into an app's own setup.
 *
 * Redirects cannot happen inside the activation hook itself,
 * so activation sets a flag option and the next admin page
 * request consumes it. The flag deletes before any guard runs,
 * so the redirect can fire at most once per activation; a guard
 * miss (bulk activation, non-admin, setup already complete)
 * simply forfeits it and the dashboard checklist carries on.
 * AJAX requests fire admin_init too and return before the flag
 * is read, so a heartbeat can neither query it nor spend it.
 *
 * An app that needs setting up after install names its wizard in
 * setupWizard() and the setting that records it in
 * setupCompletedKey() (APPS.md, Wizards). Until that setting is
 * set the app's own pages are closed: the gate sends a Works
 * Admin to the wizard and anyone else to the dashboard, where
 * the app's card says who sets it up. Books brings the first.
 */
final class SetupRedirect
{
    private const FLAG_OPTION = 'tssg_works_setup_redirect';

    /** How long one nudge into an app's setup stands per person and app. */
    private const NUDGE_TTL = 12 * HOUR_IN_SECONDS;

    public static function register(): void
    {
        register_activation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'flag']
        );

        add_action('admin_init', [self::class, 'maybeRedirect']);
    }

    /** Activation-time marker; never autoloaded, deleted on use. */
    public static function flag(): void
    {
        add_option(self::FLAG_OPTION, 1, '', 'no');
    }

    public static function maybeRedirect(): void
    {
        if (wp_doing_ajax() || !is_admin()) {
            return;
        }

        if (!get_option(self::FLAG_OPTION)) {
            self::intoApp();
            return;
        }

        delete_option(self::FLAG_OPTION);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, nothing is stored
        if (isset($_GET['activate-multi'])) {
            return;
        }

        if (Settings::bool(SettingKeys::SETUP_COMPLETED, false)) {
            return;
        }

        if (!current_user_can(Access::CAP_ADMIN)) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=tssg-setup'));
        exit;
    }

    /**
     * The gate, then the nudge. A page one app alone owns cannot
     * work while that app's setup has not finished, so it is closed
     * to everyone who may enter the app: a Works Admin is sent to
     * the wizard, with nothing remembered, since the page stays
     * closed however often it is asked for; anyone else is sent to
     * the dashboard under that app, whose own card says who sets it
     * up. The wizard's page is never redirected. A person who may not
     * enter the app is left to the page's own refusal, and a page
     * two apps share or a core container stays open.
     *
     * Otherwise an admin on a Works page under an active app whose
     * setup has not run is sent to its wizard once in twelve hours.
     * That nudge is remembered per person and app in a transient
     * (uninstall.php deletes the tssg_ transients with the rest).
     */
    private static function intoApp(): void
    {
        $page = sanitize_key((string) ($GLOBALS['plugin_page'] ?? ''));

        if (!str_starts_with($page, 'tssg-')) {
            return;
        }

        $owner = Apps::ownerOf($page);

        if ($owner !== null && Apps::needsSetup($owner) && Access::hasApp($owner)) {
            $setup = Apps::setupOf($owner);

            if ($page === $setup['slug']) {
                return;
            }

            if (current_user_can(Access::CAP_ADMIN)) {
                wp_safe_redirect($setup['url']);
                exit;
            }

            Apps::switchTo($owner);
            wp_safe_redirect(AppSwitch::homeUrl());
            exit;
        }

        if (!current_user_can(Access::CAP_ADMIN)) {
            return;
        }

        $slug = Apps::active();

        if ($slug === '' || !Apps::needsSetup($slug)) {
            return;
        }

        $setup = Apps::setupOf($slug);

        if ($page === $setup['slug'] || $page === 'tssg-setup') {
            return;
        }

        $nudge = 'tssg_works_setup_nudge_' . get_current_user_id() . '_' . $slug;

        if (get_transient($nudge)) {
            return;
        }

        set_transient($nudge, 1, self::NUDGE_TTL);

        wp_safe_redirect($setup['url']);
        exit;
    }
}
