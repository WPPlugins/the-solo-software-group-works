<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/filter-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The list's filter panel (FilterPanel): the toggle, the header a
    phone shows over the sheet, and the grid of dropdowns. Sheet, the
    same dropdowns for a sheet of their own, with Clear all at the top
    and none of the list's ids or hooks.
--}}

@if($sheet)
    <div class="tssg-filter-panel-sheet">
        <div class="tssg-filter-panel-sheet__head">
            <button type="button" class="tssg-link" data-filter-clear>Clear all</button>
        </div>
        <div class="tssg-filter-panel-sheet__grid">
            {{ $slot }}
        </div>
    </div>
@else
    {{-- Filter toggle FAB --}}
    @include('admin.partials.filter-toggle')

    {{-- Filter panel --}}
    <div id="tssg-filter-panel"
         class="tssg-filter-panel"
         style="display: none;">

        <div class="tssg-filter-header">
            <button type="button"
                    class="tssg-filter-header-clear"
                    style="visibility: hidden;">
                Clear
            </button>
            <span class="tssg-filter-title">Filters</span>
            <button type="button"
                    class="tssg-filter-close-btn"
                    title="Close filters">
                <span class="dashicons dashicons-arrow-down-alt2"></span>
            </button>
        </div>

        <div class="tssg-filter-grid">
            {{ $slot }}
        </div>

    </div>
@endif
