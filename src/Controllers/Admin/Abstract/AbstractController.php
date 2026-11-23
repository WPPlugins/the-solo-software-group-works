<?php
// src/Controllers/Admin/Abstract/AbstractController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Abstract;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Traits\ResolvesFlashNotice;
use TSSG\Works\Model\AbstractModel;

/**
 * Base class for all admin menu pages.
 *
 * Concrete classes define:
 *   - modelClass(): full class name of the model
 *   - viewPath(): Blade view (e.g. 'admin.client.residential-edit')
 *   - pageTitle(): browser title ("Edit Residential Client")
 *   - menuTitle(): menu label
 *   - menuSlug(): unique slug
 *
 * Registration attaches every page to HIDDEN_PARENT, a sentinel
 * parent that is never added as a top-level menu. WP renders no
 * sidebar row for these pages, yet they stay reachable by URL.
 * The parent is non-empty on purpose: an empty or null parent
 * makes get_admin_page_title() return null, which trips
 * strip_tags() on PHP 8.1. Module navigation lives in the header
 * bar. A page that should appear under the top-level menu
 * overrides parentSlug() to return PARENT_SLUG.
 *
 * Page access rides the submenu capability, which WordPress
 * enforces for nav and direct-URL access alike. The default
 * derives from the page's model through the Access registry;
 * pages with no single model override capability().
 *
 * A page an app owns also needs that app's grant (ROLES.md):
 * register() hooks refuseWithoutApp() on admin_init, which refuses
 * a person without it before the admin header has sent its 200,
 * so the refusal is a real 403 with a way back; renderPage()
 * restates that check before render() restates the tier check. A
 * core page is open to every tier, and a page two apps share
 * accepts any of its owners' grants. The entry gates on admin_init
 * ask appAllowed() the same way before they write or refuse
 * anything, and run after this one because parent::register()
 * hooks it first.
 */
abstract class AbstractController
{
    // Pulling a flash notice clears it, so exactly one call may run
    // per render. Holding the trait here means every admin page
    // inherits the same single call site and no subclass adds a
    // second one that swallows the notice.
    use ResolvesFlashNotice;

    /** Real top-level menu slug (the dashboard entry point). */
    protected const PARENT_SLUG = 'tssg-works';

    /** Sentinel parent for hidden pages. Never a top-level menu. */
    public const HIDDEN_PARENT = 'tssg-works-hidden';

    /** Registers the page under its parent slug. */
    public function register(): void
    {
        add_submenu_page(
            $this->parentSlug(),
            $this->pageTitle(),
            $this->sidebarTitle(),
            $this->capability(),
            $this->menuSlug(),
            [$this, 'renderPage']
        );

        add_action('admin_init', [$this, 'refuseWithoutApp']);
    }

    /**
     * The app check for this page's own request, on admin_init:
     * WordPress has resolved $plugin_page by then and sent nothing,
     * so requireApp()'s wp_die() answers with its 403 and its own
     * page rather than landing inside an admin page already begun.
     */
    public function refuseWithoutApp(): void
    {
        if (!is_admin() || wp_doing_ajax()) {
            return;
        }

        if (($GLOBALS['plugin_page'] ?? '') !== $this->menuSlug()) {
            return;
        }

        $this->requireApp();
    }

    /** The slug register() answers, so AdminMenu can place a nav entry behind it. */
    final public function pageSlug(): string
    {
        return $this->menuSlug();
    }

    /**
     * The list this page sits under, '' for a page that is a list of
     * its own or stands alone. An edit page answers its list, a view
     * and an activity page the list their back link leads to.
     * AdminMenu hands the answer to the registry, so an app that
     * places the list in its bar wears the pages under it
     * (Apps::wears(); APPS.md, Shared pages).
     */
    public function underSlug(): string
    {
        return '';
    }

    /**
     * The page callback register() hands WordPress: the app grant
     * restated, then the page's own render(). Final, so no page can
     * register a way around it. refuseWithoutApp() has answered a
     * refused request already; this is the backstop for a callback
     * reached another way.
     */
    final public function renderPage(): void
    {
        $this->requireApp();
        $this->render();
    }

    /**
     * Whether the person holds a grant for an app that owns this
     * page (Access::hasApp()); true for a core page, which no app
     * owns, and for a shared page when any owner's grant is held.
     */
    public function appAllowed(): bool
    {
        return Apps::opens($this->pageSlug());
    }

    /**
     * Refuse the request when appAllowed() is false. The 403
     * carries a way back, as AbstractViewController's does: a
     * Servicer has no toolbar, and the dashboard opens for every
     * tier.
     */
    protected function requireApp(): void
    {
        if ($this->appAllowed()) {
            return;
        }

        // A record under a list the person's own app places (an invoice
        // from Books' Invoices, for a person without the CRM): say whose
        // it is and lead back to that list.
        $list  = Apps::listAbove($this->pageSlug());
        $owner = Apps::get(Apps::ownersOf($this->pageSlug())[0] ?? '');

        if ($list !== '' && $owner !== null) {
            wp_die(
                esc_html('This record is kept in Works ' . $owner::LABEL . ', which your account does not have. A Works Admin can add it.'),
                'Access denied',
                [
                    'response'  => 403,
                    'link_url'  => esc_url(admin_url('admin.php?page=' . $list)),
                    'link_text' => 'Back to the list',
                ]
            );
        }

        wp_die('This page belongs to an app you do not have access to.', 'Access denied', [
            'response'  => 403,
            'link_url'  => esc_url(admin_url('admin.php?page=tssg-works')),
            'link_text' => 'Back to the dashboard',
        ]);
    }

    /**
     * The sidebar panels each installed app adds to this page
     * (sidebarPanels(), APPS.md "Panels"), as view names for
     * admin-edit.blade.php to include after the page's own.
     *
     * @return list<string>
     */
    protected function appSidebarPanels(): array
    {
        $panels = [];

        foreach (Apps::all() as $app) {
            foreach ($app::sidebarPanels($this->pageSlug()) as $view) {
                $panels[] = $view;
            }
        }

        return $panels;
    }

    /**
     * Capability required to open this page. Defaults to the
     * tier of the page's model; unmapped models fail closed to
     * the admin tier.
     */
    protected function capability(): string
    {
        return Access::capabilityForModel($this->modelClass());
    }

    /**
     * Parent slug passed to add_submenu_page(). Hidden by
     * default; override to PARENT_SLUG for a page that should
     * sit under the top-level menu.
     */
    protected function parentSlug(): string
    {
        return static::HIDDEN_PARENT;
    }

    /**
     * Sidebar label. Hidden pages render no sidebar row, so the
     * label is unused; returns a string (never null) regardless.
     */
    protected function sidebarTitle(): string
    {
        return '';
    }

    /**
     * Pre-formatted "X minutes" / "1 day" string for the trash
     * banner. Empty when the record is not deleted. Shared by the
     * edit and the view pages, since admin-edit.blade.php hands it
     * to the banner on both.
     */
    protected function resolveDeletedAgo(
        AbstractModel $model,
        bool $isDeleted
    ): string {
        if (!$isDeleted || empty($model->deleted_at)) {
            return '';
        }

        return human_time_diff(
            strtotime((string) $model->deleted_at),
            current_time('timestamp')
        );
    }

    abstract public function render(): void;
    abstract protected function modelClass(): string;   // (Client, Invoice)::class
    abstract protected function viewPath(): string;     // 'admin.client.list'
    abstract protected function pageTitle(): string;    // browser title
    abstract protected function menuTitle(): string;    // menu text
    abstract protected function menuSlug(): string;     // URL slug
}
