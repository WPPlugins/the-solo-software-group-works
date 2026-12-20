<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/estimate-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Estimate' : 'New Estimate')

@section('edit-hint')
    <x-tssg.page-hint text="Estimates are non-binding projections. Clients can review and optionally request a formal quote." />
@endsection

@section('main-content')
    @includeIf('admin.partials.apply-preset-slot')
    @include('admin.modules.proposal.sections.proposal-details')
    @include('admin.modules.proposal.sections.proposal-line-items')
    @include('admin.modules.proposal.sections.proposal-totals')
    @include('admin.modules.proposal.sections.proposal-terms')

    <x-tssg.attachments-section :model="$model"
        hint="Files are downloadable from the proposal link sent to the client." />

    @include('admin.modules.proposal.sections.proposal-preview')
@endsection

@section('sidebar')
    <div class="tssg-refresh-region" id="tssg-region-info">
        @include('admin.modules.proposal.sections.sidebar.proposal-info')
    </div>
    @include('admin.modules.proposal.sections.sidebar.proposal-actions')
    <x-tssg.record-conversation :record="$model" />
    @include('admin.modules.proposal.sections.sidebar.proposal-version-history')
    @include('admin.modules.proposal.sections.sidebar.proposal-activity')
@endsection
