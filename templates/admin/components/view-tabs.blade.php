<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/view-tabs.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The back link and the view modes, which every list has. Links
    to a different list are per-module and live in list-nav,
    above the search field, so this row stays modes of the list
    being shown.

    One scroll strip on mobile: one row, swipe for the rest,
    matching the settings pill bar.
--}}

<nav class="tssg-view-tabs" aria-label="View">

    <div class="tssg-view-tabs-row tssg-view-tabs-primary tssg-scroll-strip">

        {{-- Back link (sub-lists like sent log, activity, service log) --}}
        @if($resolvedBackUrl())
            <a href="{!! esc_url($resolvedBackUrl()) !!}"
               class="tssg-view-tab-link">
                <x-tssg.icon name="back" />
                {{ $backLabel ?? 'Back' }}
            </a>
            @if($showDrafts || $showTrash)
                <span class="tab-sep tab-sep-wide">|</span>
            @endif
        @endif

        {{-- All tab. A sub-list with neither drafts nor trash would
             render All as its only tab, so it hides there. --}}
        @if($showDrafts || $showTrash)
            <a href="{!! esc_url($tabUrl()) !!}"
               class="tssg-view-tab {{ $isActiveTab('default') ? 'is-active' : '' }}"
               data-view-mode="default">
                All
                <span class="tab-count" data-mode="default">
                    ({{ $viewCounts['default'] ?? 0 }})
                </span>
            </a>
        @endif

        {{-- Drafts tab --}}
        @if($showDrafts)
            <span class="tab-sep">|</span>
            <a href="{!! esc_url($tabUrl('drafts')) !!}"
               class="tssg-view-tab {{ $isActiveTab('drafts') ? 'is-active' : '' }}"
               data-view-mode="drafts">
                Drafts
                <span class="tab-count" data-mode="drafts">
                    ({{ $viewCounts['drafts'] ?? 0 }})
                </span>
            </a>
        @endif

        {{-- Trash tab --}}
        @if($showTrash)
            <span class="tab-sep">|</span>
            <a href="{!! esc_url($tabUrl('trash')) !!}"
               class="tssg-view-tab {{ $isActiveTab('trash') ? 'is-active' : '' }}"
               data-view-mode="trash">
                Trash
                <span class="tab-count" data-mode="trash">
                    ({{ $viewCounts['trash'] ?? 0 }})
                </span>
            </a>
        @endif
    </div>

</nav>
