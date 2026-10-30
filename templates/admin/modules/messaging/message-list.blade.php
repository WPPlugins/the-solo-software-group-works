<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/message-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Notifiers')

@section('content')
    <x-tssg.page-hint text="Customize email and MMS notification templates. Stock notifiers reset to defaults via the bulk action." />

    <x-tssg.list-nav :pills="$logPills" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search notifiers..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown name="type" label="Type"
            :options="$filterOptions['type'] ?? []"
            :selected="$result->filters->getValue('type', '')"
            placeholder="All Types" />
        <x-tssg.filter-dropdown name="category" label="Category"
            :options="$filterOptions['category'] ?? []"
            :selected="$result->filters->getValue('category', '')"
            placeholder="All Categories" />
        <x-tssg.filter-dropdown name="is_system" label="Source"
            :options="$filterOptions['is_system'] ?? []"
            :selected="$result->filters->getValue('is_system', '')"
            placeholder="All" />
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', [
        'viewMode'     => $viewMode,
        'extraButtons' => [
            [
                'class' => 'bulk-btn-reset-stock',
                'icon'  => 'dashicons-backup',
                'label' => 'Reset to Default',
                'modes' => 'default',
            ],
        ],
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-messaging-list"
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
        :view-mode="$viewMode"
        :system-ids="$systemIds ?? []" />

@endsection
