<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/email-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id
    ? 'Edit Email Notifier'
    : 'New Email Notifier')

@section('notices')
    {{-- The checkup's one line, drawn only while something stands
         between the business's mail and the inbox (MAIL.md, Part 20) --}}
    <x-tssg.mail-checkup :line="true" />
@endsection

@section('edit-hint')
    <x-tssg.page-hint text="Edit the subject, body, and merge tags for this email notifier." />
@endsection

@section('main-content')
    @include('admin.modules.messaging.sections.email-details')
    <x-tssg.attachments-section
        :model="$model"
        title="Attachments"
        hint="Files uploaded here will be included as email attachments when this notifier is sent." />
@endsection

@section('sidebar')
    @include('admin.modules.messaging.sections.sidebar.message-info')
@endsection
