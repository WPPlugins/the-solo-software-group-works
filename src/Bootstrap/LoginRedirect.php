<?php
// src/Bootstrap/LoginRedirect.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Sends CRM-only accounts to the CRM dashboard on login, and
 * keeps a Servicer out of the rest of WordPress.
 *
 * The login landing applies only when every role the user holds
 * is a tssg role or the subscriber floor, so an Author or Editor
 * who also has CRM access keeps the normal WordPress landing.
 * The floor counts as no WordPress presence, as it does in
 * Access::hasWordPressNav(): TeamRoleHandler adds the CRM role
 * next to the role an account already has, so the usual Servicer
 * or CRM User is a subscriber as well. Explicit destinations (a
 * deep link that bounced through wp-login, including the /tssg
 * entry flow) are always honored; only the stock wp-admin
 * landing is replaced.
 *
 * A Servicer holds read and the field tier and nothing else, yet
 * read alone still reaches the WordPress dashboard, the toolbar
 * and Application Passwords, which open the REST API. So for a
 * Servicer the dashboard redirects to the CRM, the front-end
 * toolbar is off (wp-chrome.css already hides it on CRM pages),
 * and Application Passwords are unavailable. profile.php stays
 * reachable: it is where they change their password.
 */
final class LoginRedirect
{
    public static function register(): void
    {
        add_filter('login_redirect', [self::class, 'filter'], 10, 3);
        add_action('admin_init', [self::class, 'redirectDashboard']);
        add_filter('show_admin_bar', [self::class, 'adminBar']);
        add_filter(
            'wp_is_application_passwords_available_for_user',
            [self::class, 'applicationPasswords'],
            10,
            2
        );
    }

    /**
     * @param string           $redirectTo
     * @param string           $requestedRedirectTo
     * @param WP_User|\WP_Error $user
     */
    public static function filter($redirectTo, $requestedRedirectTo, $user)
    {
        if (!$user instanceof WP_User) {
            return $redirectTo;
        }

        if (!self::isDefaultDestination((string) $requestedRedirectTo)) {
            return $redirectTo;
        }

        if (!self::isCrmOnly($user)) {
            return $redirectTo;
        }

        return admin_url('admin.php?page=tssg-works');
    }

    /**
     * True for the stock wp-admin landing. The login form posts
     * admin_url() as its default redirect_to, so both the empty
     * and admin-root forms count; anything else is a destination
     * the user actually asked for.
     */
    private static function isDefaultDestination(string $requested): bool
    {
        if ($requested === '') {
            return true;
        }

        return untrailingslashit($requested) === untrailingslashit(admin_url());
    }

    /**
     * The WordPress dashboard has nothing for a Servicer; send
     * them to the CRM's. Runs on admin_init, before any output,
     * and only for index.php, so profile.php and admin-ajax are
     * left alone.
     */
    public static function redirectDashboard(): void
    {
        global $pagenow;

        if (wp_doing_ajax() || $pagenow !== 'index.php') {
            return;
        }

        if (!self::isServicer(wp_get_current_user())) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=tssg-works'));
        exit;
    }

    /**
     * No front-end toolbar for a Servicer. WordPress ignores the
     * filter inside wp-admin, where wp-chrome.css hides the bar on
     * CRM pages instead.
     *
     * @param bool $show
     */
    public static function adminBar($show)
    {
        if (self::isServicer(wp_get_current_user())) {
            return false;
        }

        return $show;
    }

    /**
     * Application Passwords open the REST API with the account's
     * read capability, which a Servicer has no use for.
     *
     * @param bool          $available
     * @param WP_User|mixed $user
     */
    public static function applicationPasswords($available, $user)
    {
        if ($user instanceof WP_User && self::isServicer($user)) {
            return false;
        }

        return $available;
    }

    /**
     * A CRM-only account at the field tier and below core. The
     * floor role counts as no WordPress presence: a Servicer
     * assigned from the Team tab can keep the subscriber role they
     * started with.
     */
    public static function isServicer(?WP_User $user): bool
    {
        if (!$user || (int) $user->ID <= 0) {
            return false;
        }

        if (!user_can($user, Access::CAP_FIELD) || user_can($user, Access::CAP_CORE)) {
            return false;
        }

        return self::rolesBeyondCrm($user) === [];
    }

    /**
     * The account holds a tssg role and nothing else but the
     * floor. The tssg role is required: a plain subscriber would
     * otherwise land on a dashboard that refuses them.
     */
    private static function isCrmOnly(WP_User $user): bool
    {
        $crmRoles = array_intersect((array) $user->roles, array_keys(Access::ROLE_CAPS));

        return $crmRoles !== [] && self::rolesBeyondCrm($user) === [];
    }

    /** The roles left once the tssg roles and the floor are set aside. */
    private static function rolesBeyondCrm(WP_User $user): array
    {
        return array_diff(
            (array) $user->roles,
            array_keys(Access::ROLE_CAPS),
            [Access::WP_FLOOR_ROLE]
        );
    }
}
