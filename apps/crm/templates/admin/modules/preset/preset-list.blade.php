<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/preset-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Library (CRM_V2.md, section 12): Items and Presets as two
    tabs of one list page, drawn the way the Campaigns page draws
    Campaigns and Promo Codes. Each tab has its own hint, search
    placeholder and filters; the rows, the view tabs and the bulk bar
    are the list framework's. Above the Items rows, in the All view,
    a partial draws the suggestions panel while any suggestion waits.

    Each tab's hint opens on what the Library is and then says what
    its own records are, since the two are one thing at two sizes: an
    item is one line, and a preset is a whole document of lines.

    Variables from PresetListController (AbstractListController's
    tabbed set): $tabs, $activeTab, $tabCounts, $searchPlaceholder,
    $filterOptions, $showDrafts, $showTrash, $extraQuery, $itemsLabel
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Library')

@section('content')
    @if($activeTab === 'items')
        <x-tssg.page-hint text="The Library is your catalog of what you sell. An item is one line of it: a service, a product or a fee, saved once with its rate. Pick it on any line of an invoice, a proposal or a preset." />
    @else
        <x-tssg.page-hint text="The Library is your catalog of what you sell. A preset is a whole proposal, job or invoice saved to start from: its lines, picked from your items or typed, with its terms and notes. Apply one and the document is filled in." />
    @endif

    <x-tssg.list-nav
        page-slug="tssg-library-list"
        :tabs="$tabs"
        :active-tab="$activeTab"
        :tab-counts="$tabCounts" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            :placeholder="$searchPlaceholder" />
    </div>

    @if($activeTab === 'items')

        <x-tssg.filter-panel>
            <x-tssg.filter-dropdown name="active" label="Active"
                :options="$filterOptions['active'] ?? []"
                :selected="$result->filters->getValue('active', '')"
                placeholder="Active and Inactive" />
        </x-tssg.filter-panel>

    @else

        <x-tssg.filter-panel>
            <x-tssg.filter-dropdown name="created_at_range" label="Date Created"
                :options="$filterOptions['created_at_range'] ?? []"
                :selected="$result->filters->getValue('created_at_range', '')"
                placeholder="All Time" />
        </x-tssg.filter-panel>

    @endif

    <hr class="wp-header-end">

    @if($activeTab === 'items' && $viewMode === 'default')
        @includeIf('admin.modules.item.partials.item-suggestions')
    @endif

    @include('admin.partials.bulk-actions-bar', [
        'viewMode' => $viewMode,
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-library-list"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="$showDrafts"
        :show-trash="$showTrash"
        :extra-query="$extraQuery"
        :items-label="$itemsLabel" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :edit-slug-prefix="$editSlugPrefix"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode" />

@endsection
