<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/invoice-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Invoice' : 'New Invoice')

@section('edit-hint')
    {{-- Recurring banner (top of page): source, child, or one-off.
         In a partial the free build strips. --}}
    @includeIf('admin.modules.invoice.partials.invoice-recurring-banner')

    <x-tssg.page-hint text="Invoices bill clients and track payment, deposits included." />
@endsection

@section('main-content')
    @includeIf('admin.partials.apply-preset-slot')

    {{-- Pending refund request banner (AJAX-refreshed region) --}}
    <div class="tssg-refresh-region" id="tssg-region-refund-pending">
        @include('admin.modules.invoice.sections.invoice-refund-pending')
    </div>

    {{-- Overpayment credit banner (AJAX-refreshed region) --}}
    <div class="tssg-refresh-region" id="tssg-region-overpayment">
        @include('admin.modules.invoice.sections.invoice-overpayment')
    </div>

    {{-- Reminders and late fees held (AJAX-refreshed region) --}}
    <div class="tssg-refresh-region" id="tssg-region-chase">
        @include('admin.modules.invoice.partials.invoice-chase-held')
    </div>

    @include('admin.modules.invoice.sections.invoice-details')
    @include('admin.modules.invoice.sections.invoice-line-items')
    @include('admin.modules.invoice.sections.invoice-totals')
    @include('admin.modules.invoice.sections.invoice-terms')

    {{-- Recurring billing config (hidden on deposit, child, and
         one-off invoices). The config partial and the lock note
         both live in files the free build strips, so a build
         without recurring draws nothing here; on the paid build
         a license without it gets the note. --}}
    @if($showRecurringConfig)
        @if($recurringAvailable)
            @includeIf('admin.modules.invoice.partials.invoice-recurring-config')
        @elseif($recurringLocked)
            @includeIf('admin.partials.license-locked-slot', ['feature' => 'recurring'])
        @endif
    @endif

    <x-tssg.attachments-section :model="$model" />

    @include('admin.modules.invoice.sections.invoice-preview')
@endsection

@section('sidebar')
    <div class="tssg-refresh-region" id="tssg-region-info">
        @include('admin.modules.invoice.sections.sidebar.invoice-info')
    </div>

    {{-- Actions panel holds its own refreshed inner region and the
         payment/refund/credit modals as siblings. --}}
    @include('admin.modules.invoice.sections.sidebar.invoice-actions')
    <x-tssg.record-conversation :record="$model" />

    <div class="tssg-refresh-region" id="tssg-region-related">
        @include('admin.modules.invoice.sections.sidebar.invoice-related')
    </div>

    <div class="tssg-refresh-region" id="tssg-region-payment-history">
        <x-tssg.payment-history :invoice="$model" />
    </div>

    <div class="tssg-refresh-region" id="tssg-region-activity">
        @include('admin.modules.invoice.sections.sidebar.invoice-activity')
    </div>
@endsection

@section('overlays')
    {{-- Adjustment UI (sticky bar + per-row checkbox template).
         Renders outside #poststuff: adjust mode runs on terminal
         invoices, which carry .is-locked, and the lock dims and
         disables everything inside #post-body-content. --}}
    @include('admin.modules.invoice.sections.modals.adjustment-bar')
    @include('admin.modules.invoice.sections.modals.adjustment-checkbox-tpl')
@endsection
