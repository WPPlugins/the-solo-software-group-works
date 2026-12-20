<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/custom-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Custom Proposal' : 'New Custom Proposal')

@section('edit-hint')
    <x-tssg.page-hint text="Custom proposals are binding like quotes, but built for larger or specialized work that doesn't fit a standard line-item format. Upload a crafted PDF or draft directly in the editor." />
@endsection

@section('main-content')
    <x-tssg.apply-preset-bar :model="$model" :is-locked="$isLocked ?? false" />
    @include('admin.modules.proposal.sections.proposal-details')

    {{-- Custom proposals use file attachments instead of line items --}}
    <x-tssg.attachments-section :model="$model"
        hint="Upload your custom proposal document(s). These will be shown to the client on the public page." />

    @include('admin.modules.proposal.sections.proposal-deposit')
    @include('admin.modules.proposal.sections.proposal-terms')
    @include('admin.modules.proposal.sections.proposal-preview')
@endsection

@section('sidebar')
    <div class="tssg-refresh-region" id="tssg-region-info">
        @include('admin.modules.proposal.sections.sidebar.proposal-info')
    </div>
    @include('admin.modules.proposal.sections.sidebar.proposal-actions')
    <x-tssg.record-conversation :record="$model" />
    <div class="tssg-refresh-region" id="tssg-region-invoices">
        @include('admin.modules.proposal.sections.sidebar.proposal-invoices')
    </div>
    @include('admin.modules.proposal.sections.sidebar.proposal-version-history')
    @include('admin.modules.proposal.sections.sidebar.proposal-activity')
@endsection
