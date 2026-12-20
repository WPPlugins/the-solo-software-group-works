<?php
// src/Components/FilterPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Filter panel wrapper for list pages.
 *
 * Wraps the filter toggle FAB, filter header (mobile close/clear),
 * and filter grid. Every list page has the exact same header
 * boilerplate; only the filter-dropdown components inside differ.
 *
 * Usage:
 *   <x-tssg.filter-panel>
 *       <x-tssg.filter-dropdown name="status" label="Status" ... />
 *       <x-tssg.filter-dropdown name="type" label="Type" ... />
 *   </x-tssg.filter-panel>
 *
 * sheet draws the same dropdowns for a sheet of their own (the
 * picker's filters, MAIL.md, decision 185): no toggle, no header of
 * the list's, and none of the list's hooks, so paginated-search.js on
 * the page behind never takes them for its own. Clear all stands at
 * the top as a link (data-filter-clear); the sheet's caller owns what
 * it clears and what applies them. Its dropdowns are drawn with
 * :list="false" for the same reason.
 *
 *   <x-tssg.filter-panel :sheet="true">
 *       <x-tssg.filter-dropdown name="status" label="Status" :list="false" ... />
 *   </x-tssg.filter-panel>
 */
class FilterPanel extends Component
{
    public bool $sheet;

    public function __construct(bool $sheet = false)
    {
        $this->sheet = $sheet;
    }

    public function render(): string
    {
        return 'admin.components.filter-panel';
    }
}
