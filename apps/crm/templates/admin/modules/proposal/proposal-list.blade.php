<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/proposal-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Proposals')

@section('content')
    <x-tssg.page-hint text="Manage quotes, estimates, and custom proposals. Use filters to narrow by type or status." />

    <x-tssg.list-nav :pills="$logPills" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search proposals..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown name="type" label="Type"
            :options="$filterOptions['type'] ?? []"
            :selected="$result->filters->getValue('type', '')"
            placeholder="All Types" />
        <x-tssg.filter-dropdown name="status" label="Status"
            :options="$filterOptions['status'] ?? []"
            :selected="$result->filters->getValue('status', '')"
            placeholder="All Statuses" />
        <x-tssg.filter-dropdown name="created_at_range" label="Date Created"
            :options="$filterOptions['created_at_range'] ?? []"
            :selected="$result->filters->getValue('created_at_range', '')"
            placeholder="All Time" />
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', ['viewMode' => $viewMode])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-proposals-list"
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

@endsection
