<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/vendor-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Vendors list (modules/vendors.md 4) on the shared list layout:
    the Activity pill, one search box over name, contact name and
    aliases, the 1099 and balance filters, the Live / Archived toggle
    and the list stack over Vendor with the module's own rows. The
    archived view rides every paged request as a hidden filter value,
    so a later page keeps it. Every column shows at desktop widths; on
    a phone each row stacks into a card of name, badge and balance
    (vendors.css).

    Variables from VendorListController, beside the list stack's:
      $showArchived, $liveCount, $archivedCount, $rowTemplate
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Vendors')

@section('content')

    <x-tssg.page-hint
        text="Who you pay: suppliers, subcontractors, the phone company. A vendor is picked on every expense, bill and payment, and its bills and payments gather here." />

    <x-tssg.list-nav :pills="$logPills" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search vendors..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown
            name="is_1099"
            label="1099"
            :options="$filterOptions['is_1099'] ?? []"
            :selected="(string) $result->filters->getValue('is_1099', '')"
            placeholder="All vendors" />

        <x-tssg.filter-dropdown
            name="owed"
            label="Balance"
            :options="$filterOptions['owed'] ?? []"
            :selected="(string) $result->filters->getValue('owed', '')"
            placeholder="Any balance" />

        {{-- The archived view every paged request carries back
             (paginated-search.js reads .tssg-filter inputs). --}}
        @if($showArchived)
            <div class="tssg-filter" hidden>
                <input type="hidden" name="archived" value="1">
            </div>
        @endif
    </x-tssg.filter-panel>

    @include('admin.modules.vendors.partials.vendor-view-toggle')

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', ['viewMode' => $viewMode])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-vendors-list"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="false"
        :show-trash="$showTrash"
        items-label="vendors" />

    <div class="tssg-vendors">
        <x-tssg.list-display
            :result="$result"
            :model-class="$modelClass"
            :edit-slug-prefix="$editSlugPrefix"
            :columns="$columns"
            :filters-map="$filtersMap"
            :view-mode="$viewMode"
            :row-template="$rowTemplate">

            <thead>
                <tr>
                    <th class="check-column">
                        <label class="tssg-select-all">
                            <input type="checkbox" id="select-all" autocomplete="off">
                            <span class="tssg-select-all__label">Select all</span>
                        </label>
                    </th>
                    @foreach($columns as $col)
                        <th class="manage-column {{ $col['key'] === 'name' ? 'column-primary' : '' }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}{{ ($col['sortable'] ?? true) ? ' sortable' : '' }}"
                            @if($col['sortable'] ?? true) data-sort-key="{{ $col['key'] }}" @endif>
                            {{ $col['label'] }}
                            @if(($col['sortable'] ?? true) && $result->sortField === $col['key'])
                                <span class="sort-arrow dashicons dashicons-arrow-{{ $result->sortDir === 'ASC' ? 'up' : 'down' }}-alt"></span>
                            @endif
                        </th>
                    @endforeach
                    <th class="column-delete"></th>
                </tr>
            </thead>

            @include('admin.modules.vendors.vendor-rows', [
                'items'        => $result->items,
                'columns'      => $columns,
                'showArchived' => $showArchived,
            ])

        </x-tssg.list-display>
    </div>

@endsection
