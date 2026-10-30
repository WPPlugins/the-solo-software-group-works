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
}
