<?php
// src/Components/ViewTabs.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * View mode tabs for list pages: the back link and the view
 * modes (All / Drafts / Trash), as one horizontal scroll strip
 * on mobile.
 *
 * These are modes of the list being shown. Links to a different
 * list belong to x-tssg.list-nav, which sits above the search
 * field rather than in the meta row.
 *
 * backUrl takes precedence over backSlug when the back link
 * needs query params beyond just the page slug (e.g. service
 * log list linking back to a specific service edit page).
 */
class ViewTabs extends Component
{
    public string $pageSlug;
    public string $viewMode;
    public array $viewCounts;
    public bool $showDrafts;
    public bool $showTrash;
    public ?string $backSlug;
    public ?string $backUrl;
    public ?string $backLabel;
    public string $extraQuery;

    public function __construct(
        string  $pageSlug,
        string  $viewMode   = 'default',
        array   $viewCounts = [],
        bool    $showDrafts = true,
        bool    $showTrash  = true,
        ?string $backSlug   = null,
        ?string $backUrl    = null,
        ?string $backLabel  = null,
        string  $extraQuery = ''
    ) {
        $this->pageSlug   = $pageSlug;
        $this->viewMode   = $viewMode;
        $this->viewCounts = $viewCounts;
        $this->showDrafts = $showDrafts;
        $this->showTrash  = $showTrash;
        $this->backSlug   = $backSlug;
        $this->backUrl    = $backUrl;
        $this->backLabel  = $backLabel;
        $this->extraQuery = $extraQuery;
    }

    /**
     * Resolved back link URL. backUrl takes precedence over backSlug.
     */
    public function resolvedBackUrl(): ?string
    {
        if ($this->backUrl) {
            return $this->backUrl;
        }

        if ($this->backSlug) {
            return admin_url('admin.php?page=' . $this->backSlug);
        }

        return null;
    }

    /**
     * True when the request narrows the list past the view mode
     * itself, which is how log pills link in (?status=pending).
     * Derived from the URL so it agrees with the matching check
     * in paginated-search.js. tab names which list a tabbed page
     * shows and narrows none, so the second tab of a list keeps its
     * All tab lit and its empty state's Add New.
     */
    public function isNarrowed(): bool
    {
        $ignored = [
            'page', 'tab', 'view_mode', 'paged',
            'per_page', 'sort_by', 'sort_dir',
        ];

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only parameter names are examined, no value is read
        foreach (array_keys($_GET) as $key) {
            if (!in_array($key, $ignored, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A tab is active only when its mode is current AND nothing
     * has narrowed the list. Under a pill filter the list is a
     * subset, so no tab claims to be what you are looking at and
     * each stays a live link back to its full view.
     */
    public function isActiveTab(string $mode): bool
    {
        return $this->viewMode === $mode && !$this->isNarrowed();
    }

    public function tabUrl(?string $mode = null): string
    {
        $url = admin_url('admin.php?page=' . $this->pageSlug);

        if ($this->extraQuery !== '') {
            $url .= '&' . $this->extraQuery;
        }

        if ($mode && $mode !== 'default') {
            $url .= '&view_mode=' . $mode;
        }

        return $url;
    }

    public function render(): string
    {
        return 'admin.components.view-tabs';
    }
}
