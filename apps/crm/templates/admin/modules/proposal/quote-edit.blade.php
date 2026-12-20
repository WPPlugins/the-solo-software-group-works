<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/quote-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Quote' : 'New Quote')

@section('edit-hint')
    <x-tssg.page-hint text="Quotes are binding agreements. Once accepted by the client, terms and pricing are enforceable." />
@endsection

@section('main-content')
    @includeIf('admin.partials.apply-preset-slot')
    @include('admin.modules.proposal.sections.proposal-details')
    @include('admin.modules.proposal.sections.proposal-line-items')
    @include('admin.modules.proposal.sections.proposal-totals')
    @include('admin.modules.proposal.sections.proposal-deposit')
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
    <div class="tssg-refresh-region" id="tssg-region-invoices">
        @include('admin.modules.proposal.sections.sidebar.proposal-invoices')
    </div>
    @include('admin.modules.proposal.sections.sidebar.proposal-version-history')
    @include('admin.modules.proposal.sections.sidebar.proposal-activity')
@endsection
