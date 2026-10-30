<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/job-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Jobs')

@section('content')
    <x-tssg.page-hint text="Track your projects and services. Create a job from scratch or from an accepted proposal." />

    <x-tssg.list-nav :pills="$logPills" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search jobs..." />
    </div>

    <x-tssg.filter-panel>
        {{-- No type filter on a build without services: every job
             there is a project (JobListController). --}}
        @if(isset($filterOptions['type']))
            <x-tssg.filter-dropdown name="type" label="Type"
                :options="$filterOptions['type']"
                :selected="$result->filters->getValue('type', '')"
                placeholder="All Types" />
        @endif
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
        page-slug="tssg-jobs-list"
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
