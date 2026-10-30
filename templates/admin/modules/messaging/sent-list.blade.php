<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/sent-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Sent Log')

@section('content')

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search sent log..." />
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
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', [
        'viewMode'     => $viewMode,
        'extraButtons' => [
            [
                'class' => 'bulk-btn-resend',
                'icon'  => 'dashicons-controls-repeat',
                'label' => 'Resend',
                'modes' => 'default',
            ],
        ],
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-sent-log"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="false"
        :show-trash="false"
        back-slug="tssg-messaging-list"
        back-label="Notifiers"
        items-label="entries" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode"
        row-template="admin.modules.messaging.sent-log-rows">

        @include('admin.partials.list-thead', [
            'columns'    => $columns,
            'result'     => $result,
            'selectable' => true,
            'primaryKey' => 'subject_rendered',
        ])

        @include('admin.modules.messaging.sent-log-rows', [
            'items' => $result->items,
        ])

    </x-tssg.list-display>

@endsection
