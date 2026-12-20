<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/residential-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Residential Client' : 'Add Residential Client')

@section('edit-hint')
    <x-tssg.page-hint text="Manage an individual client's contact details, addresses, and communication preferences." />
    <x-tssg.client-draft-notice :model="$model" />
@endsection

@section('main-content')
    @include('admin.modules.client.sections.residential-details')
    <x-tssg.attachments-section :model="$model" />
    @if($billingPanelVisible)
        @include('admin.modules.client.sections.client-billing')
    @endif
@endsection

@section('sidebar')
    @include('admin.modules.client.sections.sidebar.client-info')
    @include('admin.modules.client.sections.sidebar.client-actions')
    <x-tssg.record-conversation :record="$model" />
    <x-tssg.related-records-panel :groups="$relatedGroups ?? []" />
    @include('admin.modules.client.sections.sidebar.client-activity')
@endsection
