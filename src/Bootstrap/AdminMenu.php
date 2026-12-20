<?php
// src/Bootstrap/AdminMenu.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Controllers\Admin;
use TSSG\Works\Controllers\Admin\AI;
use TSSG\Works\Controllers\Admin\Messaging;

/**
 * Central admin menu registration.
 *
 * Each controller registers itself via add_submenu_page, and
 * HeaderRegistry is populated alongside so the nav bar reflects
 * exactly what is active. Core registers its own pages (the
 * Dashboard, the Calendar, the activity and omni views, Reports,
 * the move, the notifiers, the logs hub, Settings, the wizard and
 * the legal gate), then each installed app's pages() and nav() in app
 * order, and the Pro overview last.
 *
 * The WP sidebar carries a single top-level entry that opens the
 * Dashboard. Every other page attaches to the sentinel parent
 * AbstractController::HIDDEN_PARENT, so it stays reachable by URL
 * without rendering a sidebar row. Module navigation lives in the
 * header bar; the parent_file filter keeps the top-level item
 * highlighted on any Works page.
 *
 * The header bar opens with the Dashboard and the Calendar, the two
 * pages every staff account has, ahead of each app's modules.
 */
final class AdminMenu
{
    /** @var array<string, true> the slugs page() has registered this request */
    private static array $registered = [];

    public static function register(): void
    {
        add_action(
            'admin_menu',
            [self::class, 'pages']
        );

        add_filter('admin_body_class', [self::class, 'bodyClasses']);

        // Hidden pages resolve to the sentinel parent, so the
        // top-level item would sit inactive. Keep it highlighted
        // while on any Works page.
        add_filter('parent_file', [self::class, 'highlightTopLevel']);
    }

    /**
     * Body classes for Works screens.
     *
     * tssg-works marks every Works screen: it is the scope of the
     * anchor-state rule in components.css (Anchor controls), which
     * the edge-to-edge header and the file modal need and .tssg-wrap
     * cannot give them, since both sit outside it.
     *
     * On the paid build wp-chrome.css hides the WordPress toolbar
     * and admin menu on every Works page; the free build strips the
     * sheet and keeps both. tssg-wp-nav restores the toolbar's menu
     * handle for accounts that have WordPress work beyond Works,
     * so a Works-only account never sees chrome it cannot use.
     *
     * The folded class this filter used to add is gone: with the
     * menu hidden there is no rail to fold, and folded would make
     * the revealed overlay a 36px icon strip instead of the full
     * menu.
     */
    public static function bodyClasses(string $classes): string
    {
        $screen = get_current_screen();

        if (!$screen || !str_contains($screen->id, 'tssg-')) {
            return $classes;
        }

        $classes .= ' tssg-works';

        if (Access::hasWordPressNav()) {
            $classes .= ' tssg-wp-nav';
        }

        return $classes;
    }

    /**
     * Marks the top-level menu item active on any TSSG page.
     * Hidden pages resolve to the sentinel parent, which is not a
     * real menu, so WP would otherwise highlight nothing.
     */
    public static function highlightTopLevel(string $parentFile): string
    {
        $page = $GLOBALS['plugin_page'] ?? '';

        if (is_string($page) && str_starts_with($page, 'tssg-')) {
            return 'tssg-works';
        }

        return $parentFile;
    }

    public static function pages(): void
    {
        self::main();
        self::core();
        self::tools();
        self::settings();
        self::apps();

        // Last, so a module page whose controller is not shipped in
        // this edition still answers its slug with the Pro page. The
        // wordpress.org build carries none of the paid modules and
        // puts nothing in the bar in their place: the one page about
        // the paid plugin is reached from the dashboard's Pro card
        // and the Plugins screen.
        Admin\ProOverviewController::register();
    }

    // -- Main menu entry

    private static function main(): void
    {
        add_menu_page(
            Edition::name(),
            Edition::name(),
            Access::CAP_FIELD,
            'tssg-works',
            [Admin\DashboardController::class, 'render'],
            'dashicons-admin-users'
        );

        HeaderRegistry::register(
            slug:    'tssg-works',
            label:   'Dashboard',
            icon:    'dashicons-dashboard',
            color:   'slate',
            order:   0,
            section: 'main'
        );

        // Calendar: field tier and in both builds, so it sits beside
        // the Dashboard for every staff account, a Servicer included.
        self::page(Admin\CalendarController::class);

        HeaderRegistry::register(
            slug:    'tssg-calendar',
            label:   'Calendar',
            icon:    'dashicons-calendar-alt',
            color:   'teal',
            order:   5,
            section: 'main'
        );
    }

    // -- Core pages

    private static function core(): void
    {
        // Activity log view (hidden, via a scoped activity list's row)
        self::page(Admin\ActivityLogViewController::class);

        // AI omni result page (hidden, reached only via a minted token)
        self::page(AI\OmniListController::class);

        // Reports: a container for the active app's catalog. Core
        // registers the page and places it in no bar; an app that has
        // reports places the slug in its own nav() (REPORTS.md).
        self::page(Admin\ReportsController::class);

        // Move from QuickBooks: a container for the cards each app
        // hands it (MOVE.md), hidden, reached from Settings > System
        // and from the pages that lead a person to bring records in.
        self::page(Admin\MoveController::class);

        // The address book and a person's page (MAIL.md, Part 10):
        // core's, placed in no bar and reached from the Mail page.
        // The paid edition's, so the free build skips both.
        self::page(Admin\AddressBookListController::class);
        self::page(Admin\PersonEditController::class);

        // The Mailboxes list and a mailbox's page (MAIL.md, Part 10,
        // decision 55): a Works Admin's, reached from Settings > Mail's
        // Mailboxes card. The paid edition's, so the free build skips both.
        self::page(Admin\MailboxesListController::class);
        self::page(Admin\MailboxEditController::class);

        // The Mail page (MAIL.md, Part 10): core's, placed in no bar
        // and reached from the envelope in the header, which every page
        // draws for a person who holds a mailbox. The paid edition's,
        // so the free build skips it.
        self::page(Admin\MailController::class);
    }

    // -- Tools

    private static function tools(): void
    {
        // Messaging
        self::page(Messaging\MessageListController::class);
        self::page(Messaging\EmailEditController::class);
        self::page(Messaging\MmsEditController::class);

        // Sent log (hidden, via Sent Logs pill)
        self::page(Messaging\MessageLogListController::class);
        self::page(Messaging\MessageLogViewController::class);

        // Inbound log view (hidden, via Logs hub Inbound tab)
        self::page(Messaging\InboundSmsLogViewController::class);

        // Consent ledger view (hidden, via Logs hub Consent tab)
        self::page(Messaging\ConsentLogViewController::class);

        // Queue view (hidden, via Logs hub Queue tab)
        self::page(Messaging\MessageQueueViewController::class);

        // AI log view (hidden, via Logs hub AI tab)
        self::page(AI\AIUsageLogViewController::class);

        HeaderRegistry::register(
            slug:    'tssg-messaging-list',
            label:   'Notifiers',
            icon:    'dashicons-email-alt',
            color:   'gold',
            order:   100,
            section: 'tools'
        );

        // Logs hub
        self::page(Admin\LogsController::class);

        HeaderRegistry::register(
            slug:    'tssg-logs',
            label:   'Logs',
            icon:    'dashicons-list-view',
            color:   'slate',
            order:   110,
            section: 'tools'
        );
    }

    // -- Settings

    private static function settings(): void
    {
        self::page(Admin\SettingsController::class);
        self::page(Admin\InstallWizardController::class);
        self::page(Admin\MailSetupController::class);
        self::page(Admin\LegalGateController::class);
    }

    // -- Apps

    /**
     * Each installed app's pages, then its nav entries, placed for
     * that app. A nav entry follows its list controller: it is
     * placed only when a page the app registered answers its slug,
     * so a paid module's entry is present on every paid checkout
     * (locked when the license says so) and absent on the
     * wordpress.org build, which puts nothing in its place.
     */
    private static function apps(): void
    {
        foreach (Apps::all() as $slug => $app) {
            foreach ($app::pages() as $controller) {
                self::page($controller, $slug);
            }

            foreach ($app::nav() as $item) {
                if (!isset(self::$registered[$item['slug']])) {
                    continue;
                }

                HeaderRegistry::register(
                    slug:    $item['slug'],
                    label:   $item['label'],
                    icon:    $item['icon'],
                    color:   $item['color'],
                    order:   $item['order'],
                    section: $item['section'],
                    app:     $slug
                );
            }
        }
    }

    /**
     * Register one controller's page, skipping any class the build
     * does not carry. The free build omits every paid module's
     * controller and relies on this skip; the paid build has every
     * class, so nothing changes there. The slug is noted so an
     * app's nav entry can follow its list controller, and an app's
     * page is recorded against the app so Apps::ownerOf() knows it.
     * A controller answers register() and pageSlug(): every
     * AbstractController does, and the four core pages that stand
     * outside it (the Calendar, Reports, Settings and the wizard)
     * answer both themselves.
     *
     * @param class-string $controller
     */
    private static function page(string $controller, string $app = HeaderRegistry::CORE): void
    {
        if (!class_exists($controller)) {
            return;
        }

        $page = new $controller();
        $page->register();

        $slug = $page->pageSlug();
        self::$registered[$slug] = true;

        if ($app !== HeaderRegistry::CORE) {
            Apps::recordPage($slug, $app);

            // The list an app's page sits under, so an app that places
            // the list wears the page as well (Apps::wears()).
            if ($page instanceof Admin\Abstract\AbstractController && $page->underSlug() !== '') {
                Apps::recordUnder($slug, $page->underSlug());
            }
        }
    }
}
