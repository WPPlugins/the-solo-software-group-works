<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/activity-log-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', $pageTitle)

@section('content')
    <x-tssg.page-hint :text="$pageHintText" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search activity..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown name="log_action" label="Action"
            :options="$filterOptions['action'] ?? []"
            :selected="$result->filters->getValue('action', '')"
            placeholder="All Actions" />
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    <x-tssg.meta-row
        :result="$result"
        :page-slug="$pageSlug"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="false"
        :show-trash="false"
        :back-slug="$backSlug"
        :back-label="$backLabel"
        items-label="entries" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode"
        row-template="admin.partials.activity-log-rows"
        :back-slug="$backSlug">

        @include('admin.partials.list-thead', [
            'columns'    => $columns,
            'result'     => $result,
            'selectable' => false,
            'primaryKey' => 'description',
        ])

        @include('admin.partials.activity-log-rows', [
            'items'    => $result->items,
            'backSlug' => $backSlug,
        ])

    </x-tssg.list-display>

@endsection
