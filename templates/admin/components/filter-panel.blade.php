<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/filter-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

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
