<?php
// src/Bootstrap/EditionSwitch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Service\LicenseService;
use TSSG\Works\Settings\Settings;

/**
 * The notice that explains a retired copy.
 *
 * The sibling guard at the top of tssg-works.php lets one edition of
 * the plugin stand down when the other is active: the free copy
 * retires itself when it finds Pro active, and a copy activated while
 * another is loaded undoes its own activation. Either way the guard
 * leaves a transient naming the copy that stood down, and this class
 * turns it into one notice on the next admin screen, which for a
 * buyer says the one thing left to do: paste the key.
 *
 * Nothing here activates or deactivates anything, and the surviving
 * edition's catch-up (schema pass, compiled-template purge, rewrite
 * flush) is UpgradeRunner's, which treats an edition change like a
 * version change.
 *
 * This is the plugin's only admin_notices use, and it belongs there:
 * the Plugins screen has no plugin header to carry a message.
 */
final class EditionSwitch
{
    /** Basename of the copy that stood down; consumed by the notice. */
    public const REFUSED_TRANSIENT = 'tssg_works_edition_refused';

    public static function register(): void
    {
        add_action('admin_notices', [self::class, 'notices']);
    }

    /**
     * One notice after a copy stood down.
     */
    public static function notices(): void
    {
        $refused = (string) get_transient(self::REFUSED_TRANSIENT);

        if ($refused === '') {
            return;
        }

        delete_transient(self::REFUSED_TRANSIENT);

        if (!current_user_can('activate_plugins')) {
            return;
        }

        $message = sprintf(
            /* translators: 1: the copy that was deactivated, 2: the edition that is active */
            esc_html__('%1$s was deactivated because %2$s is active. Both editions share the same tables, so every client, quote, invoice and file is kept.', 'the-solo-software-group-works'),
            esc_html(self::editionName($refused)),
            esc_html(Edition::name())
        );

        if (self::wantsLicenseKey()) {
            $message .= ' ' . sprintf(
                /* translators: %s: link to the license box */
                esc_html__('Enter your license key under %s.', 'the-solo-software-group-works'),
                '<a href="' . esc_url(Settings::sectionUrl('system', 'tssg-license')) . '">'
                    . esc_html__('Settings > System', 'the-solo-software-group-works') . '</a>'
            );
        }

        wp_admin_notice($message, ['type' => 'warning', 'dismissible' => true]);
    }

    /**
     * The edition a plugin basename belongs to, by its folder.
     */
    private static function editionName(string $basename): string
    {
        $folder = dirname($basename);

        if ($folder === Edition::FREE_SLUG) {
            return Edition::PRODUCT;
        }

        if ($folder === Edition::PAID_SLUG) {
            return Edition::proName();
        }

        return $basename;
    }

    /**
     * True on a paid install with no key stored yet: the one step a
     * buyer has left after the free copy stood down.
     */
    private static function wantsLicenseKey(): bool
    {
        return !Edition::isFree()
            && class_exists(LicenseService::class)
            && !LicenseService::hasKey()
            && current_user_can(Access::CAP_ADMIN);
    }
}
