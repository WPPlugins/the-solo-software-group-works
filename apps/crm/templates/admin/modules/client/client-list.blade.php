<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/client-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Clients')

@section('content')
    <x-tssg.page-hint text="Manage residential and business clients. Track contacts, addresses, and communication preferences." />

    <x-tssg.list-nav :pills="$logPills" />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search clients..." />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown name="created_at_range" label="Date Added"
            :options="$filterOptions['created_at_range'] ?? []"
            :selected="$result->filters->getValue('created_at_range', '')"
            placeholder="All Time" />
        <x-tssg.filter-dropdown name="status" label="Status"
            :options="$filterOptions['status'] ?? []"
            :selected="$result->filters->getValue('status', '')"
            placeholder="All Statuses" />
        <x-tssg.filter-dropdown name="type" label="Type"
            :options="$filterOptions['type'] ?? []"
            :selected="$result->filters->getValue('type', '')"
            placeholder="All Types" />
        <x-tssg.filter-dropdown name="currency" label="Currency"
            :options="$filterOptions['currency'] ?? []"
            :selected="$result->filters->getValue('currency', '')"
            placeholder="All Currencies" />
        <x-tssg.filter-dropdown name="sms_consent_tier" label="Text Consent"
            :options="$filterOptions['sms_consent_tier'] ?? []"
            :selected="$result->filters->getValue('sms_consent_tier', '')"
            placeholder="All" />
        <x-tssg.filter-dropdown name="marketing_optin" label="Marketing"
            :options="$filterOptions['marketing_optin'] ?? []"
            :selected="$result->filters->getValue('marketing_optin', '')"
            placeholder="All" />
        <x-tssg.filter-dropdown name="has_email" label="Email"
            :options="$filterOptions['has_email'] ?? []"
            :selected="$result->filters->getValue('has_email', '')"
            placeholder="All" />
        <x-tssg.filter-dropdown name="has_phone" label="Phone"
            :options="$filterOptions['has_phone'] ?? []"
            :selected="$result->filters->getValue('has_phone', '')"
            placeholder="All" />
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    {{-- Swap bulk actions bar for the shared bulk-send bar
         when in selection mode. The controller composes a
         single $selectionConfig dict for the active mode. --}}
    @if(!empty($selectionConfig))
        @includeIf('admin.partials.bulk-send-slot')
    @else
        @include('admin.partials.bulk-actions-bar', ['viewMode' => $viewMode])
    @endif

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-clients-list"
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

    @if($canImportExport ?? false)
        <x-tssg.client-import-modal />
        <x-tssg.client-export-modal />
    @endif

@endsection
