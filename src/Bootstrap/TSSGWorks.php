<?php
// src/Bootstrap/TSSGWorks.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\AI\AbilityRegistrar;
use TSSG\Works\Events\Events;
use TSSG\Works\Privacy\PrivacyTools;
use TSSG\Works\Utils\UploadProtection;

/**
 * The kernel: boots every subsystem once, in order, each one
 * reading a list of classes and registering what exists (BOOT.md).
 * The apps feed those lists through the Apps registry; nothing
 * here names an app.
 */
final class TSSGWorks
{
    private static ?self $instance = null;

    private function __construct()
    {
        // Paid channel only. The free build strips this file:
        // wordpress.org loads the free plugin's language packs
        // itself, and its review flags the call.
        if (class_exists(I18n::class)) {
            I18n::register();
        }

        DatabaseInstaller::register();
        UpgradeRunner::register();

        // Paid channel only. The free build strips this file and
        // updates through wordpress.org.
        if (class_exists(UpdateChecker::class)) {
            UpdateChecker::register();
        }

        RoleInstaller::register();
        AppSwitch::register();
        SetupRedirect::register();
        EditionSwitch::register();

        // Paid channel only. The free build strips the Terms
        // acknowledgement, so its pages open without one.
        if (class_exists(LegalGate::class)) {
            LegalGate::register();
        }

        LoginRedirect::register();
        LoginBranding::register();
        UploadProtection::register();
        RewriteManager::register();
        NetworkInstaller::register();
        AdminMenu::register();
        PluginActionLinks::register();
        Enqueue::register();
        DismissibleRegistry::registerDefaults();
        Ajax::register();
        Tasks::register();
        Events::register();

        // The assistant and its abilities are a paid module.
        if (class_exists(AbilityRegistrar::class)) {
            AbilityRegistrar::register();
        }

        PublicRoutes::register();
        Shortcodes::register();
        PrivacyTools::register();
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
}
