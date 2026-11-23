<?php
// src/Bootstrap/HeaderRegistry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * Central registry for admin header navigation.
 *
 * AdminMenu registers each nav entry here, core's own and each
 * installed app's. The AdminHeader component reads from this
 * registry at render time; nothing is hardcoded in the header
 * itself. The registry keeps one item per slug and a placement
 * per app (APPS.md, "Header nav per app"), so the same page can
 * sit in two apps at different positions: the CRM places
 * Invoices in its core section, Books may place it under Sales.
 *
 * Usage:
 *   HeaderRegistry::register('tssg-clients-list', 'Clients', 'dashicons-groups', 'gold', 20, 'core', app: 'crm');
 *
 * Sections are free strings per app; a separator is drawn
 * wherever the section changes. Core's are:
 *   'main'     - Dashboard and Calendar, first in the nav
 *   'tools'    - Notifiers and Logs
 * Reports is a core page core places in no bar: an app that has
 * reports places tssg-reports in its own nav(), last before the
 * tools (REPORTS.md), and an app without one shows no entry.
 * and the CRM's 'core' (Clients, Proposals, Jobs, Invoices),
 * 'features' (Campaigns, Surveys, Testimonials) and 'tools'
 * (Presets).
 *
 * Colors (maps to CSS modifier class):
 *   'gold'  - Financial/client data
 *   'teal'  - Active work / growth
 *   'slate' - System / utility
 */
final class HeaderRegistry
{
    /** The app core's own pages are placed for. */
    public const CORE = 'core';

    /** @var array<string, array> slug => slug, label, icon, color */
    private static array $items = [];

    /** @var array<string, array<string, array{order: int, section: string}>> slug => app => placement */
    private static array $placements = [];

    /**
     * Tier-2 title icon (inline SVG name) per nav module, keyed by
     * the slug used in register(), core's pages; each app's
     * titleIcons() adds its own. The dashicon stored on each nav
     * item drives nothing in the text-only nav; these are the line
     * icons shown beside the context title and reused for row
     * badges, dashboard tiles, and pickers.
     */
    private const TITLE_ICONS = [
        'tssg-works'          => 'dashboard',
        'tssg-calendar'       => 'calendar',
        'tssg-reports'        => 'report',
        'tssg-messaging-list' => 'message',
        'tssg-logs'           => 'log',
    ];

    /**
     * Per-model title-icon overrides for edit pages whose record
     * type is more specific than its nav module, keyed by the model
     * class. Core has none; each app's modelIcons() adds its own
     * (the CRM's commercial client reads better with the company
     * icon than with its nav's person).
     */
    private const MODEL_ICONS = [];

    /**
     * Register a nav item and place it for one app.
     *
     * @param string $slug     WordPress menu slug (must match add_submenu_page slug)
     * @param string $label    Human-readable nav label
     * @param string $icon     Dashicons class (e.g. 'dashicons-groups')
     * @param string $color    'gold' | 'teal' | 'slate'
     * @param int    $order    Sort order within the app's bar (lower = left-er)
     * @param string $section  The app's section (separators draw where it changes)
     * @param string $app      The placing app's slug; CORE for the pages AdminMenu registers itself
     */
    public static function register(
        string $slug,
        string $label,
        string $icon,
        string $color   = 'gold',
        int    $order   = 50,
        string $section = 'core',
        string $app     = self::CORE
    ): void {
        self::$items[$slug] = [
            'slug'  => $slug,
            'label' => $label,
            'icon'  => $icon,
            'color' => $color,
        ];

        self::$placements[$slug][$app] = [
            'order'   => $order,
            'section' => $section,
        ];
    }

    /**
     * The nav items placed for an app plus those placed for core,
     * each with that placement's order and section, sorted by
     * order. Dashboard and Calendar lead as the 'main' entries, and
     * the section change out of 'main' is what draws the first
     * separator in the bar. With no app ('' for an account that
     * holds none) the bar is core's pages alone.
     *
     * @return array[]
     */
    public static function getNavItems(string $app = ''): array
    {
        $items = [];

        foreach (self::$placements as $slug => $placements) {
            $placement = $placements[$app] ?? $placements[self::CORE] ?? null;

            if ($placement !== null) {
                $items[] = self::$items[$slug] + $placement;
            }
        }

        usort($items, fn($a, $b) => $a['order'] <=> $b['order']);

        return $items;
    }

    /**
     * Look up a single item by slug.
     */
    public static function get(string $slug): ?array
    {
        return self::$items[$slug] ?? null;
    }

    /**
     * Title icon name for a nav slug, or '' if none.
     */
    public static function titleIcon(string $slug): string
    {
        static $icons = null;

        $icons ??= Apps::merged('titleIcons', self::TITLE_ICONS);

        return $icons[$slug] ?? '';
    }

    /**
     * Title icon override for a model class, or '' if none.
     */
    public static function iconForModelClass(string $fqcn): string
    {
        static $icons = null;

        $icons ??= Apps::merged('modelIcons', self::MODEL_ICONS);

        return $icons[$fqcn] ?? '';
    }

    /**
     * Check if a slug is registered.
     */
    public static function has(string $slug): bool
    {
        return isset(self::$items[$slug]);
    }

    /**
     * Given the current page slug and an optional list URL,
     * determine which nav slug should be highlighted as active.
     */
    public static function resolveActiveSlug(string $currentSlug, ?string $listUrl = null): string
    {
        // Direct match
        if (self::has($currentSlug)) {
            return $currentSlug;
        }

        // Edit page - try list URL
        if ($listUrl) {
            parse_str(wp_parse_url($listUrl, PHP_URL_QUERY) ?? '', $params);
            $listSlug = $params['page'] ?? '';
            if ($listSlug && self::has($listSlug)) {
                return $listSlug;
            }
        }

        return '';
    }
}
