<?php
// src/Bootstrap/WizardSteps.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Service\LicenseService;

/**
 * The install wizard's steps, in order: the one list
 * InstallWizardController composes from and InstallWizardHandler
 * validates against, so a step the wizard never drew cannot be
 * reported. The license step belongs to the paid build and is
 * left out where the license code is absent; the controller
 * composes team conditionally on its own. The apps step after
 * business lists every installed app with its pitch and, where
 * the app has one, a link into its own setup (APPS.md, Wizards).
 */
final class WizardSteps
{
    public const KEYS = [
        'welcome',
        'license',
        'business',
        'apps',
        'profile',
        'connections',
        'cron',
        'team',
        'done',
    ];

    /** @return list<string> the keys this build composes */
    public static function keys(): array
    {
        if (class_exists(LicenseService::class)) {
            return self::KEYS;
        }

        return array_values(array_diff(self::KEYS, ['license']));
    }

    /**
     * The step a wizard's address asks for, when it is one of the
     * wizard's own, else ''. wizard.js mirrors the open step into
     * ?step=, so a reload returns to it. Read here for core's wizard
     * and for an app's drawn on the same shell (INSTALL_WIZARD.md,
     * The shell), each handing in its own keys.
     *
     * @param list<string> $keys
     */
    public static function requested(array $keys): string
    {
        return self::query('step', $keys);
    }

    /**
     * The page a wizard was opened from, where its address names one
     * the wizard leads back to, else ''. Mail setup opened from the
     * install wizard's Connections step leads back there.
     *
     * @param list<string> $known
     */
    public static function from(array $known): string
    {
        return self::query('from', $known);
    }

    /**
     * A value of the wizard's address, where it is one of those
     * allowed, else ''.
     *
     * @param list<string> $allowed
     */
    private static function query(string $name, array $allowed): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $value = sanitize_key($_GET[$name] ?? '');

        return $value !== '' && in_array($value, $allowed, true) ? $value : '';
    }
}
