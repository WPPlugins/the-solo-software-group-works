<?php
// src/Bootstrap/Enqueue/PublicAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Handlers\AbstractPublicAjaxHandler;

/**
 * Enqueue helper for the client-facing pages.
 *
 * Public pages render outside the theme: the controller answers on
 * template_redirect and exits, so wp_head() and wp_footer() never
 * run and nothing WordPress queues would reach the document on its
 * own. The plugin still enqueues on handles, the way the admin does,
 * and AbstractPublicController::renderPage() prints the handles
 * recorded here with wp_print_styles($handles) and
 * wp_print_scripts($handles) into the layout. The explicit-handle
 * form prints those handles and their dependencies only, whatever
 * else is queued, so another plugin's init-time enqueue (or the
 * admin bar for a logged-in operator) stays out of a client document.
 *
 * template_redirect fires after init, so none of these calls raise
 * _doing_it_wrong.
 *
 * Controllers call style(), script() and config() in handle() before
 * renderPage(); renderPage() calls base() and flushConfig() itself.
 * Nothing here prints a tag. The base stack is core's; a page's own
 * stylesheet or script names the app root it moved to.
 */
final class PublicAssets
{
    private const CSS = 'assets/css/';
    private const JS  = 'assets/js/';

    /** Style handles in enqueue order. */
    private static array $styles = [];

    /** Script handles in enqueue order. */
    private static array $scripts = [];

    /** Page config gathered by config(), printed once by flushConfig(). */
    private static array $config = [];

    private static bool $baseDone = false;

    /**
     * The stack every public page carries: the bundled fonts, the
     * public stylesheet and core's dashicons. Registers the public JS
     * core without enqueuing it, so a consumer script can depend on
     * it; core() and config() enqueue it on the pages that use it.
     * Safe to call more than once.
     */
    public static function base(): void
    {
        if (self::$baseDone) {
            return;
        }
        self::$baseDone = true;

        wp_enqueue_style(
            'tssg-public-fonts',
            AssetConfig::URL . self::CSS . 'shared/fonts.css',
            [],
            AssetConfig::version(self::CSS . 'shared/fonts.css')
        );
        self::record(self::$styles, 'tssg-public-fonts');

        wp_enqueue_style(
            'tssg-public',
            AssetConfig::URL . self::CSS . 'public/public.css',
            ['tssg-public-fonts'],
            AssetConfig::version(self::CSS . 'public/public.css')
        );
        self::record(self::$styles, 'tssg-public');

        wp_enqueue_style('dashicons');
        self::record(self::$styles, 'dashicons');

        wp_register_script(
            'tssg-public-core',
            AssetConfig::URL . self::JS . 'public/public-core.js',
            [],
            AssetConfig::version(self::JS . 'public/public-core.js'),
            true
        );
    }

    /**
     * Enqueue the public JS core (window.TSSGPublic) on this page.
     */
    public static function core(): void
    {
        self::base();
        wp_enqueue_script('tssg-public-core');
        self::record(self::$scripts, 'tssg-public-core');
    }

    /**
     * Enqueue a public stylesheet.
     *
     * @param string  $handle WP handle (must be unique)
     * @param string  $file   Path relative to assets/css/, e.g.
     *                        'public/invoice-view.css' or
     *                        'shared/promo-code-apply.css'
     * @param array   $deps   Dependency handles
     * @param ?string $root   An app's slug, or null for core
     */
    public static function style(string $handle, string $file, array $deps = ['tssg-public'], ?string $root = null): void
    {
        self::base();
        wp_enqueue_style(
            $handle,
            AssetConfig::rootUrl($root) . self::CSS . $file,
            $deps,
            AssetConfig::version(self::CSS . $file, $root)
        );
        self::record(self::$styles, $handle);
    }

    /**
     * Enqueue a public script, in the footer. No public script
     * depends on jQuery; the default dependency is the public core.
     *
     * @param string  $handle WP handle (must be unique)
     * @param string  $file   Path relative to assets/js/, e.g.
     *                        'public/invoice-pay.js' or
     *                        'shared/promo-code-apply.js'
     * @param array   $deps   Dependency handles
     * @param ?string $root   An app's slug, or null for core
     */
    public static function script(string $handle, string $file, array $deps = ['tssg-public-core'], ?string $root = null): void
    {
        self::base();
        wp_enqueue_script(
            $handle,
            AssetConfig::rootUrl($root) . self::JS . $file,
            $deps,
            AssetConfig::version(self::JS . $file, $root),
            true
        );
        self::record(self::$scripts, $handle);
    }

    /**
     * Hand the page its JS config, read through TSSGPublic.cfg().
     * Gathered here and printed once by flushConfig(), so a page
     * that calls this twice still prints one assignment.
     */
    public static function config(array $config): void
    {
        self::core();
        self::$config = array_merge(self::$config, $config);
    }

    /**
     * Print the page config as window.tssgPageConfig just ahead of
     * the public core, with the nonce every public AJAX call posts
     * beside its record token (public-core.js reads it as
     * cfg().nonce). Called by renderPage() once the page's own
     * config() calls have run; the script prints only on a page
     * that prints the core.
     *
     * An inline script on the core's handle rather than a JSON data
     * island: WordPress 6.4 wraps every inline script in a CDATA
     * comment on themes without html5 script support, which is a
     * no-op inside executable JS but breaks JSON.parse on an island.
     */
    public static function flushConfig(): void
    {
        self::base();

        $config = self::$config + [
            'nonce' => wp_create_nonce(AbstractPublicAjaxHandler::NONCE_ACTION),
        ];

        $json = wp_json_encode(
            $config,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($json === false) {
            $json = '{}';
        }

        wp_add_inline_script(
            'tssg-public-core',
            'window.tssgPageConfig = ' . $json . ';',
            'before'
        );
    }

    /**
     * Style handles recorded for this request, in enqueue order.
     */
    public static function styleHandles(): array
    {
        return self::$styles;
    }

    /**
     * Script handles recorded for this request, in enqueue order.
     */
    public static function scriptHandles(): array
    {
        return self::$scripts;
    }

    private static function record(array &$list, string $handle): void
    {
        if (!in_array($handle, $list, true)) {
            $list[] = $handle;
        }
    }
}
