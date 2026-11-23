<?php
// src/Components/ListNav.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Apps\Apps;

/**
 * The navigation row above a list's search field.
 *
 * Carries two kinds of link, in this order:
 *
 *   Tabs   switch which model the page lists without leaving it
 *          (campaigns vs promo codes, surveys vs responses, the log
 *          types on the logs hub). Each is ?tab=KEY on the same
 *          slug, so the whole list stack comes back keyed to the
 *          section with no client-side rebuild.
 *
 *   Pills  open a related list somewhere else: sent log, activity
 *          log, service log, receipts.
 *
 * They share one row because they answer the same question from a
 * standing start -- what am I looking at -- and splitting them cost
 * two stacked rows above every list. Held on one line and scrolled
 * sideways rather than wrapped.
 *
 * A page may pass either, both, or neither; nothing renders when
 * there is nothing to show.
 *
 * Tabs come from AbstractListController::tabs(), pills from
 * getLogPills(). A tab may carry a modelClass, which list-tabs.js
 * reads back off the DOM to refresh counts after a list mutation.
 *
 * Usage:
 *   <x-tssg.list-nav
 *       page-slug="tssg-surveys-list"
 *       :tabs="$tabs"
 *       :active-tab="$activeTab"
 *       :tab-counts="$tabCounts"
 *       :pills="$logPills" />
 */
class ListNav extends Component
{
    public string $pageSlug;
    public array  $tabs;
    public string $activeTab;
    public array  $tabCounts;
    public array  $pills;
    public string $ariaLabel;

    public function __construct(
        string $pageSlug  = '',
        array  $tabs      = [],
        string $activeTab = '',
        array  $tabCounts = [],
        array  $pills     = [],
        string $ariaLabel = 'List navigation'
    ) {
        $this->pageSlug  = $pageSlug;
        $this->tabs      = $tabs;
        $this->activeTab = $activeTab;
        $this->tabCounts = $tabCounts;
        // A pill leads to a page; one the person may not open is not offered.
        $this->pills     = array_values(array_filter(
            $pills,
            static fn (array $pill): bool => empty($pill['slug']) || Apps::opens((string) $pill['slug'])
        ));
        $this->ariaLabel = $ariaLabel;
    }

    public function hasTabs(): bool
    {
        return $this->pageSlug !== '' && $this->tabs !== [];
    }

    /**
     * Whether the row has any pills worth drawing. A pill with no
     * slug has nowhere to go, so it does not count toward the
     * group existing at all.
     */
    public function hasPills(): bool
    {
        foreach ($this->pills as $pill) {
            if (!empty($pill['slug'])) {
                return true;
            }
        }

        return false;
    }

    public function hasAnything(): bool
    {
        return $this->hasTabs() || $this->hasPills();
    }

    public function tabUrl(string $key): string
    {
        return admin_url(
            'admin.php?page=' . $this->pageSlug
            . '&tab=' . rawurlencode($key)
        );
    }

    public function isActive(string $key): bool
    {
        return $key === $this->activeTab;
    }

    /**
     * Display label for a tab, falling back to a readable form of
     * the key so a tab added without one still names itself.
     */
    public function tabLabel(string $key, array $tab): string
    {
        return $tab['label']
            ?? ucfirst(str_replace('_', ' ', $key));
    }

    public function tabCount(string $key): int
    {
        return (int) ($this->tabCounts[$key] ?? 0);
    }

    /**
     * Target for a pill, carrying any extra query the module needs
     * to scope the list it opens.
     */
    public function pillUrl(array $pill): string
    {
        $query = 'page=' . $pill['slug'];

        if (!empty($pill['extraQuery'])) {
            $query .= '&' . $pill['extraQuery'];
        }

        return admin_url('admin.php?' . $query);
    }

    public function render(): string
    {
        return 'admin.components.list-nav';
    }
}
