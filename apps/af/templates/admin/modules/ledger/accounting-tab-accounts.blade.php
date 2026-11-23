<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/accounting-tab-accounts.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The chart of accounts (modules/ledger.md 4), in two shapes on one
    tab. The overview groups the chart by type in LEDGER.md 1.1 order,
    each group read on its own (AccountRepository::firstOfType()):
    twelve accounts or fewer show whole, a bigger group shows ten and a
    View all link to the type's own page. That page is this tab with
    ?type=, on the standard list stack (search, meta row, list display
    with the chart's row template, infinite scroll), which ListHandler
    pages at the features tier (AfApp::readCaps()). Both shapes carry
    the Live / Archived toggle and the one search box; a term on the
    overview gives the groups way to the flat list the framework
    fills, which is why that list is drawn, hidden, from the start.
    Each group's heading opens the type's page, its Add button sits at
    the group's upper right (partials.account-add-button, the header's
    Add New look) and View all is centred under the rows.

    Variables from AccountingController::chartData(), beside the list
    stack's: $chartMode, $chartType, $chartGroups, $typeLabel (the
    type's noun, so the page reads "Expense accounts (20)"),
    $typeHint, $typeCount, $listColumns, $showArchived, $liveCount,
    $archivedCount, $showCode, $canAdd, $addLabel, $addUrl, $chartUrl,
    $searching, $subtypesJson, $typeLabelsJson, $typeNounsJson
--}}

<div class="tssg-ledger tssg-ledger-chart" data-chart-mode="{{ $chartMode }}">

    @if($chartMode === 'type')
        <div class="section-header tssg-ledger-group-head tssg-ledger-type-head">
            <div class="tssg-ledger-group-heading">
                <h3 class="section-title">{{ $typeLabel }} accounts <span class="tssg-ledger-group-count">({{ $typeCount }})</span></h3>
                <p class="section-hint">{{ $typeHint }}</p>
            </div>
            @if($canAdd && $addUrl !== '')
                @include('admin.modules.ledger.partials.account-add-button', ['type' => $chartType, 'label' => $addLabel, 'url' => $addUrl, 'reload' => true])
            @endif
        </div>
    @endif

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            :placeholder="$searchPlaceholder" />
    </div>

    @include('admin.modules.ledger.partials.chart-view-toggle')

    {{-- The scope every paged request carries back (paginated-search.js
         reads .tssg-filter inputs): the archived view and the type. --}}
    <div class="tssg-filter" hidden>
        @if($showArchived)
            <input type="hidden" name="archived" value="1">
        @endif
        @if($chartMode === 'type')
            <input type="hidden" name="type" value="{{ $chartType }}">
        @endif
    </div>

    <hr class="wp-header-end">

    @if($chartMode === 'overview')
        <div class="tssg-ledger-groups" @if($searching) hidden @endif>
            @forelse($chartGroups as $group)
                <div class="section tssg-ledger-group" id="tssg-ledger-group-{{ $group['type'] }}" data-type="{{ $group['type'] }}">
                    <div class="section-header tssg-ledger-group-head">
                        <div class="tssg-ledger-group-heading">
                            <h3 class="section-title">
                                <a href="{!! esc_url($group['typeUrl']) !!}" class="tssg-ledger-group-link">{{ $group['label'] }} <span class="tssg-ledger-group-count">({{ $group['count'] }})</span><span class="dashicons dashicons-arrow-right-alt2 tssg-ledger-group-arrow" aria-hidden="true"></span></a>
                            </h3>
                            <p class="section-hint">{{ $group['hint'] }}</p>
                        </div>
                        @if($canAdd && $group['addUrl'] !== '')
                            @include('admin.modules.ledger.partials.account-add-button', ['type' => $group['type'], 'label' => $group['addLabel'], 'url' => $group['addUrl'], 'reload' => false])
                        @endif
                    </div>

                    <div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
                        <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table">
                            @include('admin.modules.ledger.partials.account-list-thead', ['columns' => $group['columns'], 'showCode' => $showCode, 'sortable' => false])
                            <tbody>
                                @foreach($group['rows'] as $row)
                                    <x-tssg.account-row :account="$row['account']" :columns="$group['columns']" :depth="$row['depth']" />
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($group['viewAllUrl'] !== '')
                        <div class="tssg-ledger-group-foot tssg-ledger-view-all-row">
                            <a href="{!! esc_url($group['viewAllUrl']) !!}" class="tssg-link tssg-ledger-view-all">View all {{ $group['count'] }} {{ $group['noun'] }} accounts</a>
                        </div>
                    @endif
                </div>
            @empty
                <div class="section">
                    <p class="tssg-sidebar-empty-state">
                        @if($showArchived)
                            No archived accounts.
                        @else
                            No accounts yet. Finish Books setup to create your starting chart.
                        @endif
                    </p>
                </div>
            @endforelse
        </div>
    @endif

    <div class="tssg-ledger-list {{ $chartMode === 'overview' ? 'tssg-ledger-search-results' : '' }}"
         @if($chartMode === 'overview' && !$searching) hidden @endif>

        <x-tssg.meta-row
            :result="$result"
            page-slug="tssg-accounting"
            :view-mode="$viewMode"
            :view-counts="$viewCounts"
            :show-drafts="false"
            :show-trash="false"
            :back-url="$chartMode === 'type' ? $chartUrl : null"
            :back-label="$chartMode === 'type' ? 'Chart of accounts' : null"
            items-label="accounts"
            extra-query="tab=accounts" />

        <x-tssg.list-display
            :result="$result"
            :model-class="$modelClass"
            :edit-slug-prefix="$editSlugPrefix"
            :columns="$listColumns"
            :filters-map="$filtersMap"
            :view-mode="$viewMode"
            row-template="admin.modules.ledger.accounting-account-rows">

            @include('admin.modules.ledger.partials.account-list-thead', ['columns' => $listColumns, 'showCode' => $showCode, 'sortable' => true])

            @include('admin.modules.ledger.accounting-account-rows', ['items' => $result->items, 'columns' => $listColumns])

        </x-tssg.list-display>
    </div>

    @if($canAdd)
        @include('admin.modules.ledger.partials.account-quick-add-modal')
    @endif

</div>
