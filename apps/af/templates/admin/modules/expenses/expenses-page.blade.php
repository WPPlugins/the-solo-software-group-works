<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/expenses-page.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Expenses page (modules/expenses.md 4): three tabs on one list
    controller, switching by reload with ?tab=, the Campaigns mould.
    Each tab's body is its own partial, included by literal name so
    the dup gate can prove it resolves.

    Variables from ExpensesController (tabbed mode): the list stack's
    ($result, $modelClass, $editSlugPrefix, $columns, $filtersMap,
    $filterOptions, $viewMode, $viewCounts, $logPills, $addNewOptions,
    $pageTitle, $tabs, $activeTab, $tabCounts, $rowTemplate,
    $searchPlaceholder, $showDrafts, $showTrash, $extraQuery) and the
    active tab's own from afterDataLoaded().
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Expenses')

@section('content')

    <x-tssg.page-hint
        text="What the business spends: expenses paid at the time, bills to pay later, and the miles driven. Each posts to the books on its own." />

    <x-tssg.list-nav
        page-slug="tssg-expenses-list"
        :tabs="$tabs"
        :active-tab="$activeTab"
        :tab-counts="$tabCounts"
        :pills="$logPills" />

    @if($activeTab === 'expenses')
        @include('admin.modules.expenses.expenses-tab-expenses')
    @elseif($activeTab === 'bills')
        @include('admin.modules.expenses.expenses-tab-bills')
    @elseif($activeTab === 'mileage')
        @include('admin.modules.expenses.expenses-tab-mileage')
    @endif

@endsection
