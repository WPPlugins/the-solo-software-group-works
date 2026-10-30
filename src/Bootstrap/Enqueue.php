<?php
// src/Bootstrap/Enqueue.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\EditAssets;
use TSSG\Works\Bootstrap\Enqueue\GlobalAssets;
use TSSG\Works\Bootstrap\Enqueue\ListAssets;
use TSSG\Works\Bootstrap\Enqueue\SettingsAssets;
use TSSG\Works\Bootstrap\Enqueue\SharedAssets;
use TSSG\Works\Controllers\Admin\ProOverviewController;

/**
 * The asset enqueue coordinator.
 *
 * Registers WP hooks and routes to type-specific asset loaders
 * based on the current page slug: core's own stack for the page's
 * kind (dashboard, calendar, list, view, settings, edit), then the
 * owning app's enqueue() for its modules' stylesheets and scripts,
 * then the edit footer. An app's list and view pages are known
 * through its listPages() and logViewPages().
 *
 * The calendar's assets load on two pages: its own page and the
 * dashboard, whose first block is the calendar widget. Both call
 * loadCalendarAssets().
 *
 * Loader classes in Bootstrap/Enqueue/:
 *   AssetConfig     -- shared constants + DRY helpers, root-aware
 *   GlobalAssets    -- every Works admin page
 *   SharedAssets    -- reusable component loaders
 *   ListAssets      -- the list framework and core's lists
 *   EditAssets      -- the edit stack and footer, the notifier editor
 *   SettingsAssets  -- settings + setup pages
 *   PublicAssets    -- client-facing pages, which render outside
 *                      the theme with no wp_head(); their
 *                      controllers enqueue on handles and the
 *                      public layout prints those handles itself,
 *                      so nothing here hooks wp_enqueue_scripts
 */
final class Enqueue
{
    /**
     * Dashboard page slug (matches the top-level menu slug).
     */
    private const DASHBOARD_PAGE = 'tssg-works';

    /**
     * Calendar page slug (CalendarController::SLUG).
     */
    private const CALENDAR_PAGE = 'tssg-calendar';

    /**
     * Core's list-type pages that don't end with '-list'; each
     * app's listPages() adds its own.
     */
    private const EXTRA_LIST_PAGES = [
        'tssg-sent-log',
        'tssg-logs',
        'tssg-omni',
    ];

    /**
     * Core's read-only view pages, which take the messaging and
     * view stylesheets and none of the edit stack. An app's
     * logViewPages() take the view stylesheet alone, and the app
     * adds the rest.
     */
    private const LOG_VIEW_PAGES = [
        'tssg-sent-log-view',
        'tssg-inbound-log-view',
        'tssg-activity-log-view',
        'tssg-message-queue-view',
    ];

    public static function register(): void
    {
        add_action(
            'admin_enqueue_scripts',
            [self::class, 'admin']
        );
    }

    public static function admin(string $hook): void
    {
        if (!str_contains($hook, 'tssg')) {
            return;
        }

        GlobalAssets::load();
        self::adminConditional();
    }

    // Conditional routing

    private static function adminConditional(): void
    {
        // Core resolved the page slug before admin_init fired.
        $page   = sanitize_key((string) ($GLOBALS['plugin_page'] ?? ''));
        $isList = self::isListPage($page);

        // A module this build does not carry answers with the locked
        // page, which needs only the global stack.
        if (ProOverviewController::handles($page)) {
            return;
        }

        // Shared conditional components (tabs, files)
        SharedAssets::loadConditional($page, $isList);

        $kind = self::kind($page, $isList);

        self::loadCore($kind, $page);
        self::loadApp($page, $isList);

        // The footer sits after the app's module sheets, so their
        // rules keep cascading over edit.css as they did.
        if ($kind === 'edit') {
            EditAssets::footer();
        }
    }

    /** What the page is: dashboard, calendar, list, view, settings, edit, or '' for none. */
    private static function kind(string $page, bool $isList): string
    {
        if ($page === self::DASHBOARD_PAGE) {
            return 'dashboard';
        }

        if ($page === self::CALENDAR_PAGE) {
            return 'calendar';
        }

        if ($isList) {
            return 'list';
        }

        if (self::isViewPage($page)) {
            return 'view';
        }

        if (str_contains($page, 'settings')
            || str_contains($page, 'setup')) {
            return 'settings';
        }

        // All remaining tssg- pages are edit pages
        return str_starts_with($page, 'tssg-') ? 'edit' : '';
    }

    private static function loadCore(string $kind, string $page): void
    {
        switch ($kind) {
            case 'dashboard':
                self::loadCalendarAssets();
                self::loadDashboardAssets();
                break;
            case 'calendar':
                self::loadCalendarAssets();
                break;
            case 'list':
                ListAssets::load($page);
                break;
            case 'view':
                self::loadViewAssets($page);
                break;
            case 'settings':
                SettingsAssets::load();
                break;
            case 'edit':
                EditAssets::load($page);
                break;
        }
    }

    /**
     * The page's owner, else the active app, adds its own: the
     * module stylesheets and scripts of its pages, and what it
     * contributes to a core page (the CRM's badge styles on the
     * logs hub, its visit layer on the calendar).
     */
    private static function loadApp(string $page, bool $isList): void
    {
        $app = Apps::get(Apps::ownerOf($page) ?? Apps::active());

        if ($app !== null) {
            $app::enqueue($page, $isList);
        }
    }

    // Dashboard (the calendar widget first, then the tiles)

    private static function loadDashboardAssets(): void
    {
        AssetConfig::style(
            'tssg-dashboard', 'dashboard.css',
            ['tssg-components', 'tssg-calendar']
        );
    }

    // Calendar (its page, and the widget on the dashboard)

    private static function loadCalendarAssets(): void
    {
        // TSSGSave and TSSGValidation carry the Show menu's pref
        // saves; the view switch is a SegmentedToggle. The '+' on a
        // day opens the meeting modal, with its client picker, and
        // the schedule modal's service and servicer pickers are
        // searchable selects.
        SharedAssets::coreEditStack();
        SharedAssets::segmentedToggle();
        SharedAssets::searchableSelect();
        SharedAssets::meetingAssets();

        AssetConfig::style(
            'tssg-calendar', 'calendar.css',
            ['tssg-components', 'tssg-segmented-toggle']
        );
        AssetConfig::script(
            'tssg-calendar', 'calendar.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-modal-swipe',
             'tssg-save-core', 'tssg-segmented-toggle']
        );
    }

    // Read-only views (minimal assets)

    private static function loadViewAssets(string $page): void
    {
        if (in_array($page, self::LOG_VIEW_PAGES, true)) {
            AssetConfig::style(
                'tssg-messaging', 'messaging.css',
                ['tssg-components']
            );
        }

        AssetConfig::style(
            'tssg-log-view', 'log-view.css',
            ['tssg-components']
        );
    }

    // Page type helpers

    private static function isListPage(
        string $page
    ): bool {
        return str_ends_with($page, '-list')
            || in_array(
                $page, Apps::merged('listPages', self::EXTRA_LIST_PAGES), true
            );
    }

    private static function isViewPage(
        string $page
    ): bool {
        return in_array(
            $page, Apps::merged('logViewPages', self::LOG_VIEW_PAGES), true
        );
    }
}
