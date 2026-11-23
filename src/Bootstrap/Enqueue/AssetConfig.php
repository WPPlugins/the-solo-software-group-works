<?php
// src/Bootstrap/Enqueue/AssetConfig.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

/**
 * Shared asset configuration and the enqueue helpers every asset
 * router uses: one line per stylesheet or script instead of a
 * seven-line wp_enqueue_* call, with the URL, the version and the
 * area paths in one place.
 *
 * Every helper takes an optional root, an app's slug, and resolves
 * the file under that app's assets/ (apps/<slug>/assets/) instead
 * of core's. app() hands an app's router the same helpers bound
 * to its root, so an app enqueues exactly as core does.
 */
final class AssetConfig
{
    public const URL     = TSSG_WORKS_PLUGIN_URL;
    public const VERSION = TSSG_WORKS_VERSION;

    /**
     * Asset directory paths keyed by area, relative to a root.
     */
    private const PATHS = [
        'admin'  => ['css' => 'assets/css/admin/',  'js' => 'assets/js/admin/'],
        'shared' => ['css' => 'assets/css/shared/', 'js' => 'assets/js/shared/'],
        'public' => ['css' => 'assets/css/public/', 'js' => 'assets/js/public/'],
        'vendor' => ['css' => 'assets/css/vendor/', 'js' => 'assets/js/vendor/'],
    ];

    /** Image directory, relative to a root. */
    private const IMAGES = 'assets/images/';

    /** Brand mark filename, relative to the image directory. */
    private const BRAND_MARK = 'brand-tile-gold.svg';

    // -- Roots

    /** The helpers bound to an app's assets/. */
    public static function app(string $slug): AppAssets
    {
        return new AppAssets($slug);
    }

    /** The URL a root's files sit under: the plugin's, or apps/<slug>/ beneath it. */
    public static function rootUrl(?string $root = null): string
    {
        return $root === null ? self::URL : self::URL . 'apps/' . $root . '/';
    }

    /** The directory a root's files sit under, with a trailing slash. */
    public static function rootDir(?string $root = null): string
    {
        return $root === null ? TSSG_WORKS_PLUGIN_DIR : TSSG_WORKS_PLUGIN_DIR . 'apps/' . $root . '/';
    }

    /**
     * Cache-busting string for asset URLs: the plugin version with
     * the file's own mtime appended.
     *
     * The version alone is not enough. It does not move between a
     * developer's edits, and a release candidate keeps the header of
     * the last release (BUILD.md, release candidates), so every
     * candidate a staging site takes ships its assets under the same
     * ?ver=. The file changes, the URL does not, and the browser and
     * the CDN in front of the site keep serving the old copy: a
     * screen then runs last build's script against this build's PHP,
     * and a client on a public page sees a stale script with no way
     * to know.
     *
     * The mtime moves whenever the file is written, by an edit, an
     * update or an upload, so an asset busts when it actually
     * changes and caches hard until then.
     */
    public static function version(string $relativePath = '', ?string $root = null): string
    {
        if ($relativePath === '') {
            return self::VERSION;
        }

        $file  = self::rootDir($root) . ltrim($relativePath, '/');
        $mtime = is_readable($file) ? (int) filemtime($file) : 0;

        return $mtime > 0 ? self::VERSION . '.' . $mtime : self::VERSION;
    }

    // -- Styles

    /**
     * Enqueue a stylesheet.
     *
     * @param string  $handle WP handle (must be unique)
     * @param string  $file   Filename relative to area path
     * @param array   $deps   Dependency handles
     * @param string  $area   Path area key (admin|shared|public)
     * @param ?string $root   An app's slug, or null for core
     * @param string  $media  The media the sheet applies to: all, or a
     *                        query, for a page that wants a sheet at
     *                        one width alone
     */
    public static function style(string $handle, string $file, array $deps = [], string $area = 'admin', ?string $root = null, string $media = 'all'): void
    {
        wp_enqueue_style(
            $handle,
            self::rootUrl($root) . self::PATHS[$area]['css'] . $file,
            $deps,
            self::version(self::PATHS[$area]['css'] . $file, $root),
            $media
        );
    }

    /**
     * Register a stylesheet without enqueueing it, for a handle that
     * is printed by name into a document other than the current page
     * (see printStyles()). Registering twice is a no-op.
     */
    public static function registerStyle(string $handle, string $file, array $deps = [], string $area = 'admin', ?string $root = null): void
    {
        if (wp_style_is($handle, 'registered')) {
            return;
        }

        wp_register_style(
            $handle,
            self::rootUrl($root) . self::PATHS[$area]['css'] . $file,
            $deps,
            self::version(self::PATHS[$area]['css'] . $file, $root)
        );
    }

    /**
     * Versioned URL of a shipped stylesheet, for a document that
     * links it by URL rather than by handle (a frame document built
     * in the browser).
     */
    public static function styleUrl(string $file, string $area = 'admin', ?string $root = null): string
    {
        return add_query_arg(
            'ver',
            self::version(self::PATHS[$area]['css'] . $file, $root),
            self::rootUrl($root) . self::PATHS[$area]['css'] . $file
        );
    }

    /**
     * The tags WordPress prints for a list of style handles, captured
     * as a string. The explicit-handle form prints those handles and
     * their dependencies only, whatever else is queued, and skips the
     * wp_print_styles action, which is what keeps the theme, the
     * admin bar and other plugins out of a document the plugin
     * assembles itself: the public layout, and the frame documents
     * the admin previews. An empty list would mean the whole queue,
     * so it prints nothing.
     */
    public static function printStyles(array $handles): string
    {
        return self::capture('wp_print_styles', $handles);
    }

    /**
     * The tags WordPress prints for a list of script handles, captured
     * as a string. wp_print_scripts fires its action regardless of the
     * list, but nothing a callback enqueues there is printed.
     */
    public static function printScripts(array $handles): string
    {
        return self::capture('wp_print_scripts', $handles);
    }

    private static function capture(callable $printer, array $handles): string
    {
        if ($handles === []) {
            return '';
        }

        ob_start();
        $printer($handles);

        return (string) ob_get_clean();
    }

    // -- Scripts and images

    /**
     * Enqueue a script (always in footer).
     *
     * @param string  $handle WP handle (must be unique)
     * @param string  $file   Filename relative to area path
     * @param array   $deps   Dependency handles
     * @param string  $area   Path area key (admin|shared|public)
     * @param ?string $root   An app's slug, or null for core
     */
    public static function script(string $handle, string $file, array $deps = ['jquery'], string $area = 'admin', ?string $root = null): void
    {
        wp_enqueue_script(
            $handle,
            self::rootUrl($root) . self::PATHS[$area]['js'] . $file,
            $deps,
            self::version(self::PATHS[$area]['js'] . $file, $root),
            true
        );
    }

    /**
     * Register a script without enqueueing it, for a handle that is
     * printed by name into a document other than the current page
     * (see printScripts()). Registering twice is a no-op.
     */
    public static function registerScript(string $handle, string $file, array $deps = [], string $area = 'admin', ?string $root = null): void
    {
        if (wp_script_is($handle, 'registered')) {
            return;
        }

        wp_register_script(
            $handle,
            self::rootUrl($root) . self::PATHS[$area]['js'] . $file,
            $deps,
            self::version(self::PATHS[$area]['js'] . $file, $root),
            true
        );
    }

    /**
     * Absolute URL for a shipped image. For callers that need a
     * path rather than an enqueue, e.g. an <img> src.
     *
     * @param string  $file Filename relative to the image directory
     * @param ?string $root An app's slug, or null for core
     */
    public static function image(string $file, ?string $root = null): string
    {
        return self::rootUrl($root) . self::IMAGES . $file;
    }

    /**
     * Absolute URL for the brand mark. Named rather than passed
     * by filename because two unrelated surfaces render it, the
     * admin header and the install wizard, and the filename
     * belongs in one place.
     */
    public static function brandMark(): string
    {
        return self::image(self::BRAND_MARK);
    }

    /**
     * Localize a script with arbitrary data.
     */
    public static function localize(string $handle, string $objectName, array $data): void
    {
        wp_localize_script($handle, $objectName, $data);
    }
}
