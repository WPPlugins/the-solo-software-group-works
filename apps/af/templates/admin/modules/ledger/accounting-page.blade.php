<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/accounting-page.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Accounting page (modules/ledger.md 4): three tabs on one
    list controller, switching by reload with ?tab=, the Campaigns
    mould. Each tab's body is its own partial, included by literal
    name so the dup gate can prove it resolves.

    Variables from AccountingController (tabbed mode): the list
    stack's ($result, $modelClass, $editSlugPrefix, $columns,
    $filtersMap, $filterOptions, $viewMode, $viewCounts, $logPills,
    $addNewOptions, $pageTitle, $tabs, $activeTab, $tabCounts,
    $searchPlaceholder, $showDrafts, $showTrash, $extraQuery) and
    the active tab's own from afterDataLoaded().
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Accounting')

@section('content')

    <x-tssg.page-hint
        text="The chart of accounts, the journal and the periods. Every sale, payment and credit the CRM records posts here on its own." />

    <x-tssg.list-nav
        page-slug="tssg-accounting"
        :tabs="$tabs"
        :active-tab="$activeTab"
        :tab-counts="$tabCounts"
        :pills="$logPills" />

    @if($activeTab === 'accounts')
        @include('admin.modules.ledger.accounting-tab-accounts')
    @elseif($activeTab === 'journal')
        @include('admin.modules.ledger.accounting-tab-journal')
    @elseif($activeTab === 'periods')
        @include('admin.modules.ledger.accounting-tab-periods')
    @endif

@endsection
