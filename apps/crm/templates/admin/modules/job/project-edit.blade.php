<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/project-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Project' : 'New Project')

@section('edit-hint')
    <x-tssg.page-hint text="Projects are one-time engagements. Add tasks, track costs, and attach files as you work." />
@endsection

@section('main-content')
    @includeIf('admin.partials.apply-preset-slot')
    @include('admin.modules.job.sections.job-details')

    {{-- Manager reminders are a free feature in every edition. --}}
    @include('admin.modules.job.sections.project-reminders')

    @include('admin.modules.job.sections.job-tasks')
    @include('admin.modules.job.sections.job-cost-tracker')

    <x-tssg.attachments-section :model="$model" />
@endsection

@section('sidebar')
    @include('admin.modules.job.sections.sidebar.job-info')
    @include('admin.modules.job.sections.sidebar.job-actions')
    <x-tssg.record-conversation :record="$model" />
    @include('admin.modules.job.sections.sidebar.job-activity')
@endsection
