<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/invoice-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Invoices')

@section('content')
    <x-tssg.page-hint text="Manage invoices, track payments, and monitor outstanding balances." />

    <x-tssg.list-nav :pills="$logPills" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search invoices..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown name="status" label="Status"
            :options="$filterOptions['status'] ?? []"
            :selected="$result->filters->getValue('status', '')"
            placeholder="All Statuses" />
        {{-- No recurring filter on a build without recurring
             invoices (InvoiceListController). --}}
        @if(isset($filterOptions['is_recurring']))
            <x-tssg.filter-dropdown name="is_recurring" label="Type"
                :options="$filterOptions['is_recurring']"
                :selected="$result->filters->getValue('is_recurring', '')"
                placeholder="All Types" />
        @endif
        {{-- The invoices still owed, by days past their due date:
             the buckets an aging report reads (CRM_V2.md 8). --}}
        <x-tssg.filter-dropdown name="due_range" label="Due"
            :options="$filterOptions['due_range'] ?? []"
            :selected="$result->filters->getValue('due_range', '')"
            placeholder="Any Due Date" />
        <x-tssg.filter-dropdown name="created_at_range" label="Date Created"
            :options="$filterOptions['created_at_range'] ?? []"
            :selected="$result->filters->getValue('created_at_range', '')"
            placeholder="All Time" />
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    {{-- Consolidate is a paid action; a build or license without
         it draws no button, and the handler refuses anyway. --}}
    @include('admin.partials.bulk-actions-bar', [
        'viewMode'     => $viewMode,
        'extraButtons' => ($consolidationAvailable ?? false) ? [
            [
                'class' => 'bulk-btn-consolidate',
                'icon'  => 'dashicons-database',
                'label' => 'Consolidate',
                'modes' => 'default',
            ],
        ] : [],
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-invoices-list"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="$showDrafts"
        :show-trash="$showTrash" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :edit-slug-prefix="$editSlugPrefix"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode" />

    @if($canExport ?? false)
        <x-tssg.invoice-export-modal />
    @endif

@endsection
