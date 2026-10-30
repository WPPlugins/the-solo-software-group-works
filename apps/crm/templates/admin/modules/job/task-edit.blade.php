<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/task-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Standalone edit page for a single task with rich
    completion workflow.

    Variables from TaskEditController::render():
      $model            (JobTask)
      $job              (AbstractJob) parent project/service
      $jobType          (string) 'project' or 'service'
      $jobTitle         (string)
      $client           (AbstractClient|null)
      $completedByName  (string|null)
      $focusCompletion  (bool)
      $pageTitle        (string)
      $isDeleted        (bool)
      $listUrl          (string) back to parent job edit
      $headerActions    (array)
--}}

@extends('admin.layouts.admin-edit')

@section('title', ($model->title ?: 'Untitled Task') . ' - ' . $jobTitle)

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        :model="$model"
        :title="($model->title ?: 'Untitled Task') . ' - ' . $jobTitle"
        subtitle="Task"
        :list-url="$listUrl ?? null"
        :is-deleted="$isDeleted ?? false"
        :header-actions="$headerActions ?? []"
    />
@endsection

@section('edit-hint')
    <x-tssg.page-hint text="Plan the work, then complete with notes and photos. Send the results to your client when ready." />
@endsection

@section('main-content')
    @include('admin.modules.job.sections.task-details')

    @include('admin.modules.job.sections.task-completion')

    <x-tssg.attachments-section
        :model="$model"
        title="Photos / Files"
        hint="Attach photos or documents for this task."
    />
@endsection

@section('sidebar')
    @include('admin.modules.job.sections.sidebar.task-actions')
@endsection
