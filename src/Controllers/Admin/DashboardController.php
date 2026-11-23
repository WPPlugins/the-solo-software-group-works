<?php
// src/Controllers/Admin/DashboardController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Service\Acknowledgements;
use TSSG\Works\Service\DashboardLayout;

/**
 * Dashboard page, the container: the notices, the active app's
 * panels with core's calendar widget among them, then the app's
 * tile groups and core's Tools group (APPS.md, Dashboard).
 *
 * The panels come from the app's registry (dashboardPanels(), each
 * built with panel() below) in the order the person keeps them,
 * which DashboardLayout reads; an app that does not place the
 * calendar has it first, so on a phone the CRM's day is the first
 * thing under the header. Each panel reads its own data, so this
 * controller passes them nothing. From 1100px the launcher moves
 * into a narrow column beside the panels.
 *
 * Where someone lands after logging in, which makes it the one
 * page that opens the Managed AI disclosure by itself. It raises
 * the dialog only while the question is unanswered: saying no
 * once should not meet the same prompt on every login.
 *
 * The module tiles follow the header nav's rules. A tile the
 * account's tier cannot open is not drawn: WordPress would refuse
 * the page, and the remedy is a role, not a purchase. A tile for a
 * module this build does not carry is not drawn either. A tile the
 * build carries but the license does not cover stays, marked
 * locked, and opens the module's locked page, which is where it
 * sells itself; that can only happen on a paid install. The free
 * build gets one Pro card in their place.
 */
class DashboardController
{
    /** The calendar widget's key in every app's registry. */
    public const CALENDAR = 'calendar';

    public static function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can(Access::CAP_FIELD)) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $slug     = Apps::active();
        $app      = Apps::get($slug);
        $registry = DashboardLayout::registry($app);
        $panels   = DashboardLayout::arranged($slug, $registry);

        tssg_works_display_view('admin.dashboard', [
            'pageTitle'          => 'Dashboard',
            'managedConsentAuto' => Acknowledgements::managedPending(),
            'app'                => $slug,
            'pinned'             => array_values(array_filter($panels, static fn (array $panel) => $panel['pinned'])),
            'panels'             => array_values(array_filter($panels, static fn (array $panel) => !$panel['pinned'])),
            'customOrder'        => DashboardLayout::isCustom($slug, $registry),
            'tileGroups'         => self::tileGroups($app !== null ? $app::dashboardTiles() : []),
        ]);
    }

    // -- Panels

    /**
     * One panel of an app's registry, the builder every app's
     * dashboardPanels() calls. The key is what the person's order
     * stores, so it never changes once shipped, and it is a slug
     * (lowercase letters, digits and dashes), the shape
     * DashboardHandler reads a posted key in; the label is the
     * panel's name on its bar while the person arranges the
     * dashboard; the view draws the panel and draws nothing where
     * the panel has nothing for the person. A pinned panel stays
     * ahead of the rest and is not offered to move.
     *
     * @return array{key: string, label: string, view: string, pinned: bool}
     */
    public static function panel(string $key, string $label, string $view, bool $pinned = false): array
    {
        return [
            'key'    => $key,
            'label'  => $label,
            'view'   => $view,
            'pinned' => $pinned,
        ];
    }

    /**
     * Core's calendar widget as a panel, for an app that places it
     * in its own default order rather than first.
     *
     * @return array{key: string, label: string, view: string, pinned: bool}
     */
    public static function calendar(): array
    {
        return self::panel(self::CALENDAR, 'Calendar', 'admin.partials.dashboard-calendar');
    }

    // -- Tiles

    /**
     * The launcher groups the current account can use: the active
     * app's groups, then core's Tools group (Notifiers, Logs,
     * Settings); an app group with the same label as core's joins
     * it, its tiles first. Each tile is [slug, label, icon, url,
     * locked, pro]; a group whose tiles are all out of tier
     * disappears with them.
     *
     * @param array<int, array{label: string, tiles: array<int, array<string, mixed>>}> $appGroups
     * @return array<int, array{label: string, tiles: array<int, array<string, mixed>>}>
     */
    private static function tileGroups(array $appGroups): array
    {
        $tools = [
            'label' => 'Tools',
            'tiles' => [
                self::tile('tssg-messaging-list', 'Notifiers', 'message'),
                self::tile('tssg-logs',           'Logs',      'log'),
                self::tile('tssg-settings',       'Settings',  'settings'),
            ],
        ];

        // The wordpress.org build carries none of the paid modules,
        // so their tiles go and one Pro card takes their place at
        // the end of Tools, leading to the one page about Pro.
        if (ProOverviewController::stripped()) {
            $tools['tiles'][] = self::tile(
                ProOverviewController::PRO_SLUG,
                'Pro',
                'pro',
                pro: true
            );
        }

        $groups = [];

        foreach ($appGroups as $group) {
            if ($group['label'] === $tools['label']) {
                $tools['tiles'] = array_merge($group['tiles'], $tools['tiles']);
                continue;
            }

            $groups[] = $group;
        }

        $groups[] = $tools;

        $visible = [];

        foreach ($groups as $group) {
            // A module this build does not carry loses its tile; the
            // Pro tile is the one handled slug that stays.
            $tiles = array_values(array_filter(
                $group['tiles'],
                static fn (array $tile) => (
                    $tile['slug'] === ProOverviewController::PRO_SLUG
                    || !ProOverviewController::handles($tile['slug'])
                ) && Access::can(Access::capabilityForNavSlug($tile['slug']))
            ));

            if ($tiles !== []) {
                $visible[] = ['label' => $group['label'], 'tiles' => $tiles];
            }
        }

        return $visible;
    }

    /**
     * One card, the builder every app's dashboardTiles() calls.
     * Locked means the build carries the module but the license
     * does not cover it; pro marks the free build's card for the
     * paid plugin. Feature and tier ride along so the locked
     * partial can compose its own hint. A tile opens its slug's
     * page unless a URL is given (a signed Add New link, so a
     * Servicer's Log a trip opens a fresh draft).
     *
     * @return array{slug: string, label: string, icon: string, url: string, locked: bool, pro: bool, primary: bool, feature: string, tier: string}
     */
    public static function tile(
        string $slug,
        string $label,
        string $icon,
        string $feature = '',
        bool   $primary = false,
        bool   $locked  = false,
        bool   $pro     = false,
        string $url     = ''
    ): array {
        $locked = $locked || (
            $feature !== ''
            && Access::carries($feature)
            && !Access::allows($feature)
        );

        return [
            'slug'    => $slug,
            'label'   => $label,
            'icon'    => $icon,
            'url'     => $url !== '' ? $url : admin_url('admin.php?page=' . $slug),
            'locked'  => $locked,
            'pro'     => $pro,
            'primary' => $primary,
            'feature' => $feature,
            'tier'    => $feature !== '' ? ucfirst(Access::featureTier($feature)) : '',
        ];
    }
}
