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
 */
class FilterPanel extends Component
{
    public function render(): string
    {
        return 'admin.components.filter-panel';
    }
}
