<?php
// src/Service/SetupEnvironment.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Data\Countries;
use TSSG\Works\Utils\BladeProtection;

/**
 * Environment checks for the install wizard Welcome step.
 *
 * Each check is a row: id, label, pass, and a fix hint shown
 * only on failure. Nothing here blocks the wizard; failures
 * render amber with guidance. Consumed by
 * InstallWizardController for the initial render and by
 * InstallWizardHandler for the re-check and the
 * enable-permalinks action.
 */
final class SetupEnvironment
{
    private const PHP_MIN = '8.3';

    /**
     * The first release of each PHP branch carrying the October 2026
     * security fixes (CVE-2026-109618 and CVE-2026-109619, remote
     * code execution without a login). A branch absent here is newer
     * than the fixes and passes. Advisory only: the host updates PHP,
     * not the plugin, and some hosts apply the fix without changing
     * the version number, so the hint says to ask them.
     */
    private const PHP_PATCHED = [
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    ];

    /**
     * All checks in display order.
     *
     * @return array<int, array{id: string, label: string, pass: bool, hint: string, action: string}>
     */
    public static function checks(): array
    {
        return [
            self::row(
                'php',
                __('PHP 8.3 or newer', 'the-solo-software-group-works'),
                version_compare(PHP_VERSION, self::PHP_MIN, '>='),
                sprintf(
                    /* translators: %s: current PHP version */
                    __('This server runs PHP %s. Ask your host to switch the site to PHP 8.3 or newer.', 'the-solo-software-group-works'),
                    PHP_VERSION
                )
            ),
            self::row(
                'php_patch',
                __('PHP security patches current', 'the-solo-software-group-works'),
                self::phpPatched(),
                sprintf(
                    /* translators: 1: current PHP version, 2: the first release of its branch with the fixes */
                    __('This server runs PHP %1$s. The October 2026 PHP security fixes arrived in %2$s; ask your host to update. Some hosts apply the fix without changing the version number, so ask which they did.', 'the-solo-software-group-works'),
                    PHP_VERSION,
                    self::phpPatchedMinimum()
                )
            ),
            self::row(
                'sodium',
                __('Sodium encryption extension', 'the-solo-software-group-works'),
                function_exists('sodium_crypto_secretbox'),
                __('The sodium PHP extension protects stored API keys. It ships with PHP 8.3; ask your host to enable it.', 'the-solo-software-group-works')
            ),
            self::row(
                'https',
                __('Site served over HTTPS', 'the-solo-software-group-works'),
                str_starts_with(home_url(), 'https://'),
                __('Client-facing links and card payments need HTTPS. Enable SSL for the site, then update the WordPress Address and Site Address to https.', 'the-solo-software-group-works')
            ),
            self::row(
                'permalinks',
                __('Pretty permalinks enabled', 'the-solo-software-group-works'),
                (string) get_option('permalink_structure') !== '',
                __('Public client pages (proposals, invoices, feedback) need pretty permalinks.', 'the-solo-software-group-works'),
                'permalinks'
            ),
            self::row(
                'outbound',
                __('Outbound HTTPS reachable', 'the-solo-software-group-works'),
                self::outboundReachable(),
                __('The server could not reach the internet over HTTPS. Card payments and every other connected service need outbound requests; ask your host whether outbound HTTPS is blocked.', 'the-solo-software-group-works')
            ),
            self::row(
                'uploads',
                __('Uploads folder writable', 'the-solo-software-group-works'),
                self::uploadsWritable(),
                __('WordPress cannot write to the uploads folder, so logos, photos, and attachments will fail. Fix the folder permissions with your host.', 'the-solo-software-group-works')
            ),
            self::row(
                'blade_cache',
                __('Template cache writable', 'the-solo-software-group-works'),
                self::bladeCacheWritable(),
                __('The plugin compiles its templates into wp-content/uploads/tssg-works/private/blade-cache. Make the uploads folder writable by the web server so that directory can be created and written to.', 'the-solo-software-group-works')
            ),
        ];
    }

    /** Whether every check passes. */
    public static function allPass(): bool
    {
        foreach (self::checks() as $check) {
            if (!$check['pass']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the running PHP carries the October 2026 security
     * fixes, by version number. Shared with the dashboard checklist.
     */
    public static function phpPatched(): bool
    {
        $minimum = self::phpPatchedMinimum();

        return $minimum === '' || version_compare(PHP_VERSION, $minimum, '>=');
    }

    /**
     * The first release of the running branch with the fixes, or ''
     * when the branch is newer than them.
     */
    public static function phpPatchedMinimum(): string
    {
        $branch = implode('.', array_slice(explode('.', PHP_VERSION), 0, 2));

        return self::PHP_PATCHED[$branch] ?? '';
    }

    /**
     * Country code inferred from the WordPress locale region
     * suffix (de_DE -> DE), or '' when the locale carries no
     * region or the region is not a known country.
     */
    public static function localeCountry(): string
    {
        $region = strtoupper(substr((string) strrchr(get_locale(), '_'), 1));

        return isset(Countries::all()[$region]) ? $region : '';
    }

    private static function row(
        string $id,
        string $label,
        bool   $pass,
        string $hint,
        string $action = ''
    ): array {
        return [
            'id'     => $id,
            'label'  => $label,
            'pass'   => $pass,
            'hint'   => $hint,
            'action' => $action,
        ];
    }

    /**
     * Tolerant reachability probe. Any HTTP response counts as
     * reachable; only a transport-level failure (DNS, TLS,
     * firewall) fails the check.
     *
     * The target is Stripe's API host because card payments are
     * the one outbound service every edition can use, and nothing
     * identifying is sent: no path, no body, no site data. It is
     * not a licensing or telemetry call.
     */
    private static function outboundReachable(): bool
    {
        $response = wp_remote_get('https://api.stripe.com', [
            'timeout'     => 5,
            'redirection' => 1,
        ]);

        return !is_wp_error($response);
    }

    private static function uploadsWritable(): bool
    {
        $uploads = wp_upload_dir();

        return empty($uploads['error'])
            && wp_is_writable((string) $uploads['basedir']);
    }

    /**
     * The compiled-template cache lives under the private uploads
     * subtree and is created on demand by BladeProtection::ensure().
     * None of that subtree exists before the first render, so the
     * check climbs to the nearest directory that does and asks
     * whether the tree can be built there.
     */
    private static function bladeCacheWritable(): bool
    {
        $dir = BladeProtection::cacheDir();

        while (!is_dir($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }

        return wp_is_writable($dir);
    }
}
