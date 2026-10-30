<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/preset-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Presets')

@section('content')
    <x-tssg.page-hint text="Reusable field templates for proposals, jobs, and invoices. Apply a preset to fill multiple fields in one click." />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search presets..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown name="created_at_range" label="Date Created"
            :options="$filterOptions['created_at_range'] ?? []"
            :selected="$result->filters->getValue('created_at_range', '')"
            placeholder="All Time" />
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', [
        'viewMode' => $viewMode,
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-presets-list"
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
