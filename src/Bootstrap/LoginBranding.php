<?php
// src/Bootstrap/LoginBranding.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Components\LoginBrand;
use TSSG\Works\Components\LoginFooter;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * TSSG-branded login screen for people arriving at the CRM.
 *
 * /tssg redirects into wp-admin, so a logged-out visitor lands on
 * wp-login.php with the CRM page preserved as redirect_to. That is
 * the screen this brands: same WordPress form, same cookies,
 * nonces, rate limiting, password reset, and whatever auth plugins
 * the site runs. Nothing about authentication moves into the
 * plugin, which is the point. A hand-rolled form at /tssg would
 * mean owning all of that, and owning it worse.
 *
 * Branding is conditional and applies only when the login is headed
 * somewhere in the CRM. Someone signing in to write a post gets
 * their own site's login screen and nothing here is enqueued on it.
 *
 * Lost password carries no redirect_to of its own, so a marker query
 * arg carries the branding from the login screen into the request
 * form and back through its validation errors. Two screens in the
 * reset chain stay stock by design: the check-your-email
 * confirmation, whose redirect core builds without a filter worth
 * relying on, and the emailed reset link, which arrives with no
 * context at all.
 *
 * The identity on the card is the site's own, not TSSG's. See
 * LoginBrand.
 */
final class LoginBranding
{
    /** Query arg that carries branding where redirect_to cannot. */
    public const MARKER = 'tssg';

    public static function register(): void
    {
        add_action('login_enqueue_scripts', [self::class, 'styles']);
        add_filter('login_body_class',      [self::class, 'bodyClass']);
        add_filter('login_message',         [self::class, 'brand']);
        add_action('login_footer',          [self::class, 'footer']);

        add_filter('lostpassword_url',  [self::class, 'lostPasswordUrl']);
        add_action('lostpassword_form', [self::class, 'lostPasswordField']);

        add_filter('logout_redirect', [self::class, 'logoutRedirect'], 10, 2);
    }

    // -- Sign out

    /**
     * Send a CRM sign-out straight to the branded login.
     *
     * The account menu asks to come back to the dashboard, which costs
     * three round trips: wp-login logs the user out and bounces to the
     * dashboard, the dashboard is behind auth so auth_redirect bounces
     * back to wp-login, and only then is there a form. On a phone that
     * is three page loads to reach a text field, and whatever the
     * browser paints in between is not ours.
     *
     * Resolving it to the login URL here makes it one hop. The
     * destination is preserved inside redirect_to, so the next sign-in
     * still lands on the dashboard, and loggedout keeps core's own
     * confirmation notice.
     *
     * @param string $redirectTo
     * @param string $requested
     * @return string
     */
    public static function logoutRedirect($redirectTo, $requested = ''): string
    {
        $target = (string) $requested !== ''
            ? (string) $requested
            : (string) $redirectTo;

        if (!self::targetsCrm($target)) {
            return (string) $redirectTo;
        }

        return add_query_arg('loggedout', 'true', wp_login_url($target));
    }

    // -- Shell

    /** Brand styles and fonts, on CRM-bound logins only. */
    public static function styles(): void
    {
        if (!self::isCrmBound()) {
            return;
        }

        AssetConfig::style('tssg-fonts', 'fonts.css', [], 'shared');
        AssetConfig::style('tssg-login', 'login.css', ['tssg-fonts']);
    }

    /**
     * Scope class for the stylesheet. Everything in login.css hangs
     * off it, so a stray cached sheet on an unbranded login has
     * nothing to match.
     *
     * @param array $classes
     * @return array
     */
    public static function bodyClass($classes): array
    {
        $classes = (array) $classes;

        if (self::isCrmBound()) {
            $classes[] = 'tssg-login';
        }

        return $classes;
    }

    // -- Blocks

    /**
     * Brand lockup above the form. Rides login_message because that
     * is the only hook inside #login and above the error region, so
     * the lockup keeps the top of the card whether or not the
     * attempt failed.
     *
     * @param string $message
     * @return string
     */
    public static function brand($message): string
    {
        $message = (string) $message;

        if (!self::isCrmBound()) {
            return $message;
        }

        return self::view(new LoginBrand(self::action())) . $message;
    }

    /** Help line and link row, below the card. */
    public static function footer(): void
    {
        if (!self::isCrmBound()) {
            return;
        }

        $footer = new LoginFooter(self::action());
        tssg_works_display_view($footer->render(), $footer->viewData());
    }

    // -- Lost password

    /**
     * Carry the marker onto the lost password link, since that
     * screen has no redirect_to to recognise.
     *
     * @param string $url
     * @return string
     */
    public static function lostPasswordUrl($url): string
    {
        $url = (string) $url;

        return self::isCrmBound()
            ? add_query_arg(self::MARKER, '1', $url)
            : $url;
    }

    /**
     * Carry the marker across the lost password POST, so a
     * validation error re-renders branded.
     *
     * Echoed rather than templated: a hidden input carries no
     * presentation, and a Blade file for one field would be
     * ceremony around a constant string.
     */
    public static function lostPasswordField(): void
    {
        if (!self::isCrmBound()) {
            return;
        }

        echo '<input type="hidden" name="' . esc_attr(self::MARKER) . '" value="1" />';
    }

    // -- Internal

    /**
     * Whether this login is on its way into the CRM.
     *
     * Reads the destination WordPress itself preserved. The value is
     * only ever compared, never followed: wp_safe_redirect and core's
     * own redirect_to validation decide where the browser actually
     * goes after a successful sign-in. Nothing here grants access, so
     * a forged marker buys a visitor a stylesheet and nothing else.
     *
     * Interim logins are excluded outright. Core renders those in a
     * small iframe over wp-admin, and a masthead and a card are the
     * wrong furniture for a modal.
     */
    private static function isCrmBound(): bool
    {
        static $bound = null;

        if ($bound !== null) {
            return $bound;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only presentation switch on wp-login.php; nothing here grants access
        if (isset($_REQUEST['interim-login'])) {
            return $bound = false;
        }

        if (isset($_REQUEST[self::MARKER])) {
            return $bound = true;
        }

        return $bound = self::targetsCrm(
            sanitize_text_field(wp_unslash($_REQUEST['redirect_to'] ?? ''))
        );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * True when a redirect_to points at a CRM admin page on this
     * site. Parsed rather than matched as a substring, so a foreign
     * URL that merely contains the page slug does not qualify.
     */
    private static function targetsCrm(string $target): bool
    {
        if ($target === '') {
            return false;
        }

        $parts = wp_parse_url($target);

        if (!is_array($parts)) {
            return false;
        }

        // A relative destination has no host and is this site by
        // definition; an absolute one has to name it.
        if (isset($parts['host'])) {
            $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);

            if (strcasecmp((string) $parts['host'], $host) !== 0) {
                return false;
            }
        }

        $adminPath = (string) wp_parse_url(admin_url('admin.php'), PHP_URL_PATH);

        if (($parts['path'] ?? '') !== $adminPath) {
            return false;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);

        return str_starts_with((string) ($query['page'] ?? ''), 'tssg-');
    }

    /** The wp-login action this request is rendering. */
    private static function action(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only presentation switch on wp-login.php; nothing here grants access
        return sanitize_key((string) ($_REQUEST['action'] ?? 'login'));
    }

    /**
     * Render a component outside the <x-tssg.*> tag path.
     *
     * These two are never written as tags, so they are not in the
     * ComponentRegistrar; wp-login is not a Blade-rendered page and
     * the hooks hand us a string slot rather than a template. The
     * component still owns every decision, which is the part that
     * matters.
     */
    private static function view(object $component): string
    {
        return tssg_works_render_view($component->render(), $component->viewData());
    }
}
