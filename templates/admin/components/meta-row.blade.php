<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/meta-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="tssg-meta-row">
    <span id="results-count" class="tssg-results-count"
          data-items-label="{{ $itemsLabel }}">
        Showing
        <strong>{{ count($result->items) }}</strong>
        of
        <strong>{{ $result->total }}</strong>
        {{ $itemsLabel }}
    </span>

    <x-tssg.view-tabs
        :page-slug="$pageSlug"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="$showDrafts"
        :show-trash="$showTrash"
        :back-slug="$backSlug"
        :back-url="$backUrl"
        :back-label="$backLabel"
        :extra-query="$extraQuery"
    />
</div>
