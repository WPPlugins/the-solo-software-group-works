<?php
// src/Components/MetaRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * Results count + view tabs row for list pages. Log pills are
 * not here; they render above the search field through
 * x-tssg.list-nav.
 *
 * backUrl: full URL for the back link when the target page
 * needs query params beyond a simple slug (e.g. service log
 * list -> service edit with ?id=X). Takes precedence over
 * backSlug.
 */
class MetaRow extends Component
{
    public PaginatedResult $result;
    public string $pageSlug;
    public string $viewMode;
    public array $viewCounts;
    public bool $showDrafts;
    public bool $showTrash;
    public ?string $backSlug;
    public ?string $backUrl;
    public ?string $backLabel;
    public string $itemsLabel;
    public string $extraQuery;

    public function __construct(
        PaginatedResult $result,
        string  $pageSlug,
        string  $viewMode   = 'default',
        array   $viewCounts = [],
        bool    $showDrafts = true,
        bool    $showTrash  = true,
        ?string $backSlug   = null,
        ?string $backUrl    = null,
        ?string $backLabel  = null,
        string  $itemsLabel = 'items',
        string  $extraQuery = ''
    ) {
        $this->result     = $result;
        $this->pageSlug   = $pageSlug;
        $this->viewMode   = $viewMode;
        $this->viewCounts = $viewCounts;
        $this->showDrafts = $showDrafts;
        $this->showTrash  = $showTrash;
        $this->backSlug   = $backSlug;
        $this->backUrl    = $backUrl;
        $this->backLabel  = $backLabel;
        $this->itemsLabel = $itemsLabel;
        $this->extraQuery = $extraQuery;
    }

    public function render(): string
    {
        return 'admin.components.meta-row';
    }
}
