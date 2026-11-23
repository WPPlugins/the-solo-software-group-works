<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/taxes-page.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Taxes page (modules/taxes.md 4): the tabs on one list
    controller, switching by reload with ?tab=, the Accounting page's
    mould. The worklists are the pills beside the tabs, on every tab:
    Due in the danger tone and Not assigned in the warning tone, each
    drawn only above zero. Each tab's body is its own partial, included
    by literal name so the dup gate can prove it resolves.

    Variables from TaxesController (tabbed mode): the list stack's
    ($result, $modelClass, $editSlugPrefix, $columns, $filtersMap,
    $filterOptions, $viewMode, $viewCounts, $logPills, $addNewOptions,
    $pageTitle, $tabs, $activeTab, $tabCounts, $rowTemplate,
    $searchPlaceholder, $showDrafts, $showTrash, $extraQuery), the
    page's own ($canAdmin) and the active tab's from afterDataLoaded().
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Taxes')

@section('content')

    <x-tssg.page-hint
        text="What the government wants: the sales tax you collected, by agency and by filing period. File each return with its agency, then mark the period filed here, oldest first, and record the payment. Books keeps the figures you filed at and files nothing itself." />

    <x-tssg.list-nav
        page-slug="tssg-taxes"
        :tabs="$tabs"
        :active-tab="$activeTab"
        :tab-counts="$tabCounts"
        :pills="$logPills" />

    @if($activeTab === '1099s')
        @include('admin.modules.taxes.taxes-tab-1099s')
    @elseif($activeTab === 'year-end')
        @include('admin.modules.taxes.taxes-tab-year-end')
    @elseif($activeTab === 'rates')
        @include('admin.modules.taxes.taxes-tab-rates')
    @else
        @include('admin.modules.taxes.taxes-tab-sales-tax')
    @endif

@endsection
