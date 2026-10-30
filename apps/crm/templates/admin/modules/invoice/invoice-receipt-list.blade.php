<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/invoice-receipt-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Payment Receipts')

@section('content')
    <x-tssg.page-hint text="A log of all payment receipts generated for invoices." />

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            placeholder="Search receipts..." />
    </div>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', [
        'viewMode'     => $viewMode,
        'hideDefault'  => true,
        'extraButtons' => [
            [
                'class' => 'bulk-btn-resend-receipt',
                'icon'  => 'dashicons-controls-repeat',
                'label' => 'Resend Receipt',
                'modes' => 'default',
            ],
        ],
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-invoice-receipts"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="false"
        :show-trash="false"
        back-slug="tssg-invoices-list"
        back-label="Invoices"
        items-label="receipts" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode"
        row-template="admin.modules.invoice.invoice-receipt-list-rows">

        @include('admin.partials.list-thead', [
            'columns'    => $columns,
            'result'     => $result,
            'selectable' => true,
            'primaryKey' => 'reference_number',
        ])

        @include('admin.modules.invoice.invoice-receipt-list-rows', [
            'items' => $result->items,
        ])

    </x-tssg.list-display>

@endsection
