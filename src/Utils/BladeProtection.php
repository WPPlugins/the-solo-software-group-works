<?php
// src/Utils/BladeProtection.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

use TSSG\Works\Bootstrap\Edition;

/**
 * Hardens the compiled Blade template cache.
 *
 * Blade compiles every template to a PHP file. Those files used to
 * sit in their own wp-content directory, inside the web root, with
 * nothing stopping a direct request for one. The cache now lives at
 * uploads/tssg-works/private/blade-cache, which UploadProtection
 * already denies, and writes its own deny rules on top so the
 * directory is covered even if the parent rules are ever removed.
 *
 * Two layers, because neither covers every host:
 *   .htaccess   Apache and LiteSpeed
 *   web.config  IIS
 *
 * nginx honours neither. Hosts running it need a location rule
 * denying wp-content/uploads/tssg-works/private; the randomized
 * parent path is the fallback there, same posture as private
 * attachments.
 *
 * ensure() is idempotent and cheap. bootstrap-blade calls it
 * before the compiler is constructed.
 */
final class BladeProtection
{
    private const CACHE_SUBDIR = 'tssg-works/private/blade-cache';

    /**
     * Prepended to every template before Blade compiles it, so the
     * guard lands inside each compiled file.
     *
     * This is the layer that covers hosts where .htaccess and
     * web.config mean nothing, nginx above all. A compiled template
     * fetched directly stops at the first statement instead of
     * running.
     */
    public const GUARD = "<?php defined('ABSPATH') || exit; ?>";

    /** Bump whenever GUARD changes so existing caches repopulate. */
    private const GUARD_VERSION = '1';

    private const STAMP_FILE = '.guard-version';

    /** Files that must survive a dev cache clear or a purge. */
    public const PROTECTED_FILES = [
        'index.php',
        '.htaccess',
        'web.config',
        self::STAMP_FILE,
    ];

    /**
     * Absolute path to the compiled template cache.
     */
    public static function cacheDir(): string
    {
        return wp_upload_dir()['basedir'] . '/' . self::CACHE_SUBDIR;
    }

    /**
     * Create the cache directory and its deny rules if missing.
     */
    public static function ensure(): void
    {
        $dir = self::cacheDir();

        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        self::writeIfMissing($dir . '/.htaccess', self::htaccess());
        self::writeIfMissing($dir . '/web.config', self::webConfig());
        self::writeIfMissing($dir . '/index.php', "<?php\n// Silence is golden.\n");

        self::syncGuardVersion($dir);
    }

    /**
     * The compiler's prepare-strings callback.
     *
     * Registered through BladeCompiler::prepareStringsForCompilationUsing(),
     * a public method, rather than by subclassing the compiler. No vendor
     * signature is overridden, so a later Illuminate release cannot turn
     * this into a fatal.
     *
     * The callbacks run at the top of compileString(), before any parsing.
     * Blade passes a literal PHP block through untouched, so the guard
     * reaches the compiled file verbatim and emits nothing at render.
     */
    public static function guard(string $template): string
    {
        return self::GUARD . $template;
    }

    /**
     * Repopulate the cache when the guard changes.
     *
     * Blade recompiles a template only when its source is newer than the
     * compiled copy. Without this, an update that changes the guard would
     * leave every existing install serving unguarded compiled files until
     * someone happened to edit a template. Stamping the directory and
     * purging on a mismatch makes the update self-healing on every site,
     * with no manual step for the customer.
     */
    private static function syncGuardVersion(string $dir): void
    {
        $stamp = $dir . '/' . self::STAMP_FILE;

        if (
            is_file($stamp)
            && trim((string) @file_get_contents($stamp)) === self::GUARD_VERSION
        ) {
            return;
        }

        self::purgeCompiled($dir);
        @file_put_contents($stamp, self::GUARD_VERSION);
    }

    /**
     * Delete compiled templates, leaving the directory's own files.
     */
    public static function purgeCompiled(string $dir = ''): void
    {
        $dir = $dir !== '' ? $dir : self::cacheDir();

        foreach ((array) glob($dir . '/*') as $file) {
            if (!is_file($file)) {
                continue;
            }

            if (in_array(basename($file), self::PROTECTED_FILES, true)) {
                continue;
            }

            wp_delete_file($file);
        }
    }

    private static function writeIfMissing(string $path, string $contents): void
    {
        if (!file_exists($path)) {
            @file_put_contents($path, $contents);
        }
    }

    private static function htaccess(): string
    {
        return '# ' . Edition::PRODUCT . " compiled templates.\n"
            . "# Generated PHP, never served directly.\n\n"
            . "<IfModule mod_authz_core.c>\n"
            . "    Require all denied\n"
            . "</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n"
            . "    Order allow,deny\n"
            . "    Deny from all\n"
            . "</IfModule>\n\n"
            . "Options -Indexes\n";
    }

    private static function webConfig(): string
    {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<configuration>\n"
            . "  <system.webServer>\n"
            . "    <authorization>\n"
            . "      <deny users=\"*\" />\n"
            . "    </authorization>\n"
            . "  </system.webServer>\n"
            . "</configuration>\n";
    }
}
