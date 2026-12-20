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
use TSSG\Works\Controllers\Admin\MailController;
use TSSG\Works\Controllers\Admin\ProOverviewController;
use TSSG\Works\Handlers\ReportExplainHandler;
use TSSG\Works\ImportExport\Move\Move;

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
 * loadCalendarAssets(). The report stylesheet and its chart script
 * load on two as well: the Reports page and the dashboard, for the
 * report panels an app lists there. The move page is core's and its
 * cards are the apps': every app that hands it a card is asked for
 * its own assets there, whichever app is active (MOVE.md, Cards).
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
        'tssg-reports',
        'tssg-address-book',
        'tssg-mailboxes',
    ];

    /**
     * Reports page slug (ReportsController::SLUG). A list-type page:
     * it takes the list stack for its tabs, its filter panel and its
     * table's look, then its own stylesheet and scripts.
     */
    private const REPORTS_PAGE = 'tssg-reports';

    /**
     * The Mail page's slug (MailController::SLUG, named here as a
     * string since the free build has no such class). A page of its
     * own kind: a list and a reading pane on one screen, which takes
     * the list's look and none of the edit stack's saving.
     */
    private const MAIL_PAGE = 'tssg-mail';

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

    /** What the page is: dashboard, calendar, mail, list, view, settings, edit, or '' for none. */
    private static function kind(string $page, bool $isList): string
    {
        if ($page === self::DASHBOARD_PAGE) {
            return 'dashboard';
        }

        if ($page === self::CALENDAR_PAGE) {
            return 'calendar';
        }

        if ($page === self::MAIL_PAGE) {
            return 'mail';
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
                self::loadReportStyle();
                self::loadReportChartScript();
                break;
            case 'calendar':
                self::loadCalendarAssets();
                break;
            case 'list':
                ListAssets::load($page);
                if ($page === self::REPORTS_PAGE) {
                    self::loadReportAssets();
                }
                break;
            case 'view':
                self::loadViewAssets($page);
                break;
            case 'settings':
                SettingsAssets::load();
                break;
            case 'mail':
                self::loadMailAssets();
                break;
            case 'edit':
                EditAssets::load($page);
                if ($page === Move::PAGE) {
                    self::loadMoveAssets();
                }
                break;
        }
    }

    /**
     * The page's owners, else the active app, add their own: the
     * module stylesheets and scripts of its pages, and what an app
     * contributes to a core page (the CRM's badge styles on the
     * logs hub, its visit layer on the calendar). A shared page (the
     * CRM's Invoices list placed in Books' bar) has two owners and
     * takes both, in app order, so the owning app's list scripts
     * load whichever app the person is in.
     *
     * An app that adds a sidebar panel to another app's edit page
     * (sidebarPanels(), APPS.md "Panels") is asked too, after the
     * owners and only for a person who may enter it, so a panel that
     * saves something brings its own script; one that only shows
     * figures enqueues nothing for the page and nothing changes.
     *
     * The calendar draws every app's entries, so on its page each app
     * the person holds that places some (calendarKinds()) is asked as
     * well, whichever app is active: with Books active the CRM's visit
     * sheet drew its Move and its field actions with no script behind
     * them, and they did nothing (the sweep of 19 November 2026).
     */
    private static function loadApp(string $page, bool $isList): void
    {
        $owners = Apps::ownersOf($page);
        if ($owners === []) {
            $owners = [Apps::active()];
        }

        // The move page belongs to no app and draws a card for each
        // app that hands it one, so each of those brings what its
        // cards' own controls need.
        if ($page === Move::PAGE) {
            $owners = [];
            foreach (Apps::forUser() as $slug) {
                $app = Apps::get($slug);
                if ($app !== null && $app::moveCards() !== []) {
                    $owners[] = $slug;
                }
            }
        }

        foreach (Apps::forUser() as $slug) {
            $app = Apps::get($slug);
            if ($app === null || in_array($slug, $owners, true)) {
                continue;
            }
            // The Mail page runs every app's actions and draws its client
            // card, whichever app is active: each brings what they open
            $mailSeams = $page === self::MAIL_PAGE && ($app::mailActions() !== [] || $app::mailPanels() !== []);

            if ($mailSeams || $app::sidebarPanels($page) !== [] || ($page === self::CALENDAR_PAGE && $app::calendarKinds() !== [])) {
                $owners[] = $slug;
            }
        }

        foreach ($owners as $slug) {
            $app = Apps::get($slug);
            if ($app !== null) {
                $app::enqueue($page, $isList);
            }
        }
    }

    // Dashboard (the calendar widget first, then the tiles)

    private static function loadDashboardAssets(): void
    {
        AssetConfig::style(
            'tssg-dashboard', 'dashboard.css',
            ['tssg-components', 'tssg-calendar']
        );

        // Arrange moves the panels the way line items move,
        // with bindDragDrop, which needs jQuery alone; the line
        // item lifecycle that wants the save and toast cores is
        // never started here.
        AssetConfig::script('tssg-line-items-core', 'line-items-core.js', ['jquery']);
        AssetConfig::script(
            'tssg-dashboard-arrange', 'dashboard-arrange.js',
            ['jquery', 'tssg-ajax-core', 'tssg-line-items-core']
        );

        // Not now on the card that offers an app's setup, drawn for
        // a Works Admin alone (x-tssg.app-setup-offer).
        if (Access::can(Access::CAP_ADMIN)) {
            AssetConfig::script(
                'tssg-app-setup-offer', 'app-setup-offer.js',
                ['jquery', 'tssg-ajax-core']
            );
        }
    }

    // The move (a workflow on the list layout's header and the edit
    // layout's sections: the drop zone is core's upload zone, the way
    // back the list stack's, the rest the move's own)

    private static function loadMoveAssets(): void
    {
        SharedAssets::fileUpload();
        AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);
        SharedAssets::move();
    }

    // The Mail page (the list's look for its rows and cards, the
    // segmented look for Mine and Everyone, the sealed frame every
    // email is drawn in, then the page's own sheet and script, which
    // the free build does not carry)

    private static function loadMailAssets(): void
    {
        if (!class_exists(MailController::class)) {
            return;
        }

        AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);
        SharedAssets::segmentedToggle();
        SharedAssets::sealedFrame();
        // The sender card folds on a phone through the collapsible
        // Section (MAIL.md, decision 162)
        SharedAssets::sectionCollapse();

        AssetConfig::style('tssg-mail-page', 'mail-page.css', ['tssg-components', 'tssg-lists', 'tssg-section-collapse']);
        AssetConfig::script(
            'tssg-mail-page', 'mail.js',
            ['jquery', 'tssg-ajax-core', 'tssg-toast-core', 'tssg-undo-core', 'tssg-sealed-frame', 'tssg-sheet', 'tssg-section-collapse']
        );
        // Snooze, the nudge and swipe (MAIL.md, Part 14)
        AssetConfig::script(
            'tssg-mail-extras', 'mail-extras.js',
            ['jquery', 'tssg-ajax-core', 'tssg-toast-core', 'tssg-undo-core', 'tssg-sheet', 'tssg-mail-page']
        );
    }

    // Reports (its page; the stylesheet also dresses the dashboard's
    // report panels)

    private static function loadReportAssets(): void
    {
        // The toolbar's basis is the segmented toggle's markup, which
        // the shared handler drives.
        SharedAssets::segmentedToggle();

        self::loadReportStyle();

        AssetConfig::script(
            'tssg-report-params', 'report-params.js',
            ['jquery', 'tssg-paginated-search', 'tssg-segmented-toggle']
        );

        self::loadReportChartScript();

        // Explain, where the build carries it: paid, and stripped
        // from the free build with its handler.
        if (class_exists(ReportExplainHandler::class)) {
            AssetConfig::style(
                'tssg-report-explain', 'report-explain.css',
                ['tssg-report']
            );
            AssetConfig::script(
                'tssg-report-explain', 'report-explain.js',
                ['jquery', 'tssg-ajax-core']
            );
        }
    }

    /** The charts' hover layer: the Reports page, and the dashboard's report panels. */
    private static function loadReportChartScript(): void
    {
        AssetConfig::script(
            'tssg-report-chart', 'report-chart.js',
            ['jquery', 'tssg-dom-core']
        );
    }

    private static function loadReportStyle(): void
    {
        AssetConfig::style(
            'tssg-stat-strip', 'stat-strip.css',
            ['tssg-components']
        );
        AssetConfig::style(
            'tssg-report', 'report.css',
            ['tssg-components', 'tssg-stat-strip']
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

        // The detail sheet is x-tssg.sheet, whose assets GlobalAssets
        // loads; named here so the calendar's own follow them.
        AssetConfig::style(
            'tssg-calendar', 'calendar.css',
            ['tssg-components', 'tssg-segmented-toggle', 'tssg-sheet']
        );
        AssetConfig::script(
            'tssg-calendar', 'calendar.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-sheet',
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
