<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/filter-toggle.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Filter Toggle FAB

    Desktop: plain text toggle — no chrome, just "Filters" text with arrow.
    Mobile: becomes a fixed arrow-split FAB (bottom-right corner).
            Gold icon panel with dashicons-filter + dark navy label.

    The filter panel itself lives in the list page blade (not here), so it
    can be filled with page-specific filter dropdowns.

    JS hooks (paginated-search.js):
      #tssg-filter-toggle   — toggles .tssg-filter-panel visibility
      #tssg-filter-clear    — resets all filter selects to empty
      .filter-count         — JS populates with active count, e.g. "(2)"
      .filter-arrow         — CSS rotates 180deg when aria-expanded="true"

    Include at the top of the filter section in list page blades:
      @include('admin.partials.filter-toggle')
--}}

<div class="tssg-filter-toggle-container">

    {{-- Filter toggle — plain text on desktop, arrow-split FAB on mobile --}}
    <button type="button"
            class="tssg-filter-toggle-btn"
            id="tssg-filter-toggle"
            aria-expanded="false"
            aria-controls="tssg-filter-panel">

        {{-- Icon panel — hidden on desktop, gold arrow-split on mobile (CSS) --}}
        <span class="filter-fab-icon btn-icon-panel">
            <span class="dashicons dashicons-filter"></span>
        </span>

        {{-- Label panel — plain text on desktop, styled navy block on mobile (CSS) --}}
        <span class="filter-fab-label">
            <span class="filter-label-text">Filters</span>
            <span class="filter-count"></span>
            <span class="filter-arrow dashicons dashicons-arrow-down-alt2"></span>
        </span>

    </button>

    {{-- Clear button — JS shows this when filters are active --}}
    <button type="button"
            class="tssg-filter-clear-btn"
            id="tssg-filter-clear"
            style="display: none;"
            title="Clear all filters">
        <span class="clear-desktop">Clear Filters</span>
        <span class="clear-mobile dashicons dashicons-no-alt"></span>
    </button>

</div>
