<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/logs/logs-hub.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Logs hub page. Tabbed view rendering each log type
    inline with full search, filter, and pagination.

    Tab switching is a page reload with ?tab= param, through
    the shared x-tssg.list-nav. paginated-search.js handles
    AJAX search/scroll via the data-row-template attribute.

    Messages tab: checkboxes + bulk resend bar.
    Queue tab: checkboxes + bulk Cancel Send bar, no filter
    panel (search covers content + module).
    Activity / Inbound / Consent tabs: read-only, no checkboxes.
    The Consent tab is the append-only ledger; no retention task
    touches it.

    Variables from LogsController:
      $activeTab, $tabs, $tabCounts, $result,
      $modelClass, $columns, $filtersMap,
      $filterOptions, $rowTemplate,
      $backLabel, $backSlug,
      $queueHold  (string)  the Queue tab's line while the hourly
                            limit holds emails back, else ''
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Logs')

@section('content')

    {{-- Log type navigation --}}
    <x-tssg.list-nav
        page-slug="tssg-logs"
        :tabs="$tabs"
        :active-tab="$activeTab"
        :tab-counts="$tabCounts"
        aria-label="Log type" />

    @if($activeTab === 'queue')
        <x-tssg.page-hint text="Automated rows are queued in advance and send only while their condition still holds. For example, an overdue-invoice reminder is scheduled when the invoice is created, then cancels itself if the invoice is paid before its send date." />
    @endif

    {{-- The hourly limit is holding emails back (MAIL.md, Pacing) --}}
    @if($queueHold !== '')
        <x-tssg.page-hint :text="$queueHold" icon="clock" />
    @endif

    {{-- Search --}}
    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search {{ strtolower($tabs[$activeTab]['label']) }}..."
        />
    </div>

    {{-- Filter FAB + panel. The Queue tab has no filter
         dropdowns (status is fixed to the live queue and
         search already covers content + module), so the FAB
         is hidden there. --}}
    @if($activeTab !== 'queue')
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
                <span class="tssg-filter-title">
                    Filters
                </span>
                <button type="button"
                        class="tssg-filter-close-btn"
                        title="Close filters">
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
            </div>

            <div class="tssg-filter-grid">
                @if($activeTab === 'messages')
                    <x-tssg.filter-dropdown
                        name="type"
                        label="Type"
                        :options="$filterOptions['type'] ?? []"
                        :selected="$result->filters->getValue('type', '')"
                        placeholder="All Types"
                    />

                    <x-tssg.filter-dropdown
                        name="status"
                        label="Status"
                        :options="$filterOptions['status'] ?? []"
                        :selected="$result->filters->getValue('status', '')"
                        placeholder="All Statuses"
                    />
                @elseif($activeTab === 'activity')
                    <x-tssg.filter-dropdown
                        name="log_action"
                        label="Action"
                        :options="$filterOptions['action'] ?? []"
                        :selected="$result->filters->getValue('action', '')"
                        placeholder="All Actions"
                    />
                @elseif($activeTab === 'inbound')
                    <x-tssg.filter-dropdown
                        name="keyword"
                        label="Keyword"
                        :options="$filterOptions['keyword'] ?? []"
                        :selected="$result->filters->getValue('keyword', '')"
                        placeholder="All Keywords"
                    />

                    <x-tssg.filter-dropdown
                        name="log_action"
                        label="Action"
                        :options="$filterOptions['action_taken'] ?? []"
                        :selected="$result->filters->getValue('action_taken', '')"
                        placeholder="All Actions"
                    />
                @elseif($activeTab === 'consent')
                    <x-tssg.filter-dropdown
                        name="consent_type"
                        label="Consent"
                        :options="$filterOptions['consent_type'] ?? []"
                        :selected="$result->filters->getValue('consent_type', '')"
                        placeholder="All Types"
                    />

                    <x-tssg.filter-dropdown
                        name="event"
                        label="Event"
                        :options="$filterOptions['event'] ?? []"
                        :selected="$result->filters->getValue('event', '')"
                        placeholder="All Events"
                    />
                @elseif($activeTab === 'ai')
                    <x-tssg.filter-dropdown
                        name="status"
                        label="Status"
                        :options="$filterOptions['status'] ?? []"
                        :selected="$result->filters->getValue('status', '')"
                        placeholder="All Statuses"
                    />
                @else
                    {{-- An app's tab (logTabs()): one dropdown per filter in
                         its map, named by the tab's filterLabels or the key. --}}
                    @foreach($filtersMap as $filterKey => $paramName)
                        @if($filterKey !== 'search' && !empty($filterOptions[$filterKey]))
                            <x-tssg.filter-dropdown
                                :name="$paramName"
                                :label="$tabs[$activeTab]['filterLabels'][$filterKey] ?? ucfirst(str_replace('_', ' ', $filterKey))"
                                :options="$filterOptions[$filterKey]"
                                :selected="$result->filters->getValue($filterKey, '')"
                                :placeholder="'All ' . ($tabs[$activeTab]['filterLabels'][$filterKey] ?? ucfirst(str_replace('_', ' ', $filterKey))) . 's'"
                            />
                        @endif
                    @endforeach
                @endif
            </div>
        </div>
    @endif

    <hr class="wp-header-end">

    {{-- Bulk actions bar (messages + queue tabs) --}}
    @if(in_array($activeTab, ['messages', 'queue'], true))
        <div id="bulk-actions-bar"
             style="display: none;"
             data-view-mode="default"
             role="toolbar"
             aria-label="Bulk actions">

            <span id="selected-count">
                <span class="count-number">0</span>
                selected
                <button type="button"
                        class="bulk-deselect"
                        title="Clear selection"
                        aria-label="Clear selection">
                    &times;
                </button>
            </span>

            <div class="bulk-actions-buttons">
                @if($activeTab === 'messages')
                    <button type="button"
                            class="bulk-btn bulk-btn-resend"
                            data-modes="default">
                        <span class="bulk-btn-icon">
                            <span class="dashicons dashicons-controls-repeat"></span>
                        </span>
                        <span class="bulk-btn-label">
                            Resend
                        </span>
                    </button>
                @elseif($activeTab === 'queue')
                    <button type="button"
                            class="bulk-btn bulk-btn-cancel-queue"
                            data-modes="default">
                        <span class="bulk-btn-icon">
                            <span class="dashicons dashicons-dismiss"></span>
                        </span>
                        <span class="bulk-btn-label">
                            Cancel Send
                        </span>
                    </button>
                @endif
            </div>
        </div>
    @endif

    {{-- Results + back link --}}
    <div class="tssg-meta-row">
        <span id="results-count"
              class="tssg-results-count"
              data-items-label="entries">
            Showing
            <strong>{{ count($result->items) }}</strong>
            of
            <strong>{{ $result->total }}</strong>
            entries
        </span>

        <nav class="tssg-view-tabs" aria-label="View">
            @if(!empty($backSlug))
                <a href="{!! esc_url(admin_url('admin.php?page=' . $backSlug)) !!}"
                   class="tssg-view-tab-link">
                    <x-tssg.icon name="back" />
                    {{ $backLabel }}
                </a>
            @endif
        </nav>
    </div>

    {{-- Main table --}}
    <div class="tssg-list-table-wrapper">
        <table class="tssg-list-table tssg-list-table--cards"
               id="tssg-list-table"
               data-model-class="{{ $modelClass }}"
               data-sort-by="{{ $result->sortField ?? 'created_at' }}"
               data-sort-dir="{{ $result->sortDir ?? 'DESC' }}"
               data-columns="{{ wp_json_encode($clientColumns) }}"
               data-filters="{{ wp_json_encode($filtersMap) }}"
               data-filters-sig="{{ $filtersSig }}"
               data-columns-sig="{{ $columnsSig }}"
               data-view-mode="default"
               data-row-template="{{ $rowTemplate }}"
               data-back-slug="tssg-logs">

            <thead>
                <tr>
                    @if(in_array($activeTab, ['messages', 'queue'], true))
                        <th class="check-column">
                            <label class="tssg-select-all">
                                <input type="checkbox"
                                       id="select-all">
                                <span class="tssg-select-all__label">Select all</span>
                            </label>
                        </th>
                    @endif

                    @foreach($columns as $col)
                        <th class="manage-column
                            {{ ($col['sortable'] ?? true) ? 'sortable' : '' }}
                            {{ $loop->first
                                ? 'column-primary' : '' }}"
                            @if($col['sortable'] ?? true) data-sort-key="{{ $col['key'] }}" @endif>
                            {{ $col['label'] }}
                            @if(($col['sortable'] ?? true) && $result->sortField === $col['key'])
                                <span class="sort-arrow" aria-hidden="true">
                                    {{ $result->sortDir === 'ASC'
                                        ? '↑' : '↓' }}
                                </span>
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>

            @include($rowTemplate, [
                'items'      => $result->items,
                'columns'    => $columns,
                'selectable' => in_array($activeTab, ['messages', 'queue'], true),
                'backSlug'   => 'tssg-logs',
            ])
        </table>
    </div>

    {{-- Infinite scroll sentinel --}}
    <div id="infinite-scroll-sentinel"
         data-has-more="{{ $result->hasMorePages() ? 'true' : 'false' }}"
         data-next-page="{{ $result->currentPage + 1 }}"
         data-per-page="{{ $result->perPage }}"
         data-total-pages="{{ $result->totalPages() }}"
         data-total-items="{{ $result->total }}">
    </div>

@endsection
