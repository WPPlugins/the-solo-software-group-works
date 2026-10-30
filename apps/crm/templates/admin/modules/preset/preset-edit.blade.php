<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/preset-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Preset' : 'New Preset')

@section('main-content')

    {{-- Header section: name, admin note, priority flag, title template --}}
    <x-tssg.section title="Preset Details" id="tssg-preset-header"
        hint="Library settings for this preset. The title template applies to proposals, jobs, and invoices on apply.">

        <x-tssg.field
            :model="$model"
            name="name"
            label="Name"
            placeholder="e.g. Weekly Lawn Mow"
            :required="true" />

        <x-tssg.textarea
            :model="$model"
            name="admin_note"
            label="Admin note"
            placeholder="Optional internal note about this preset (not applied to records)"
            :rows="2" />

        <x-tssg.checkbox
            :model="$model"
            name="is_priority"
            label="Priority preset"
            hint="Priority presets are shown first in the apply dropdown. Multiple presets can be marked as priority." />

        <x-tssg.field
            :model="$model"
            name="title_template"
            label="Title template"
            placeholder="{client_name} Lawn - {month} {year}"
            hint="Tokens: {client_name}, {today}, {month}, {year}, {service_title}. If any token cannot resolve yet (e.g. no client picked), the title stays blank and resolves automatically once the missing context is filled in." />

    </x-tssg.section>

    {{-- Common section: shared by Proposal + Invoice, plus description for Job --}}
    @include('admin.modules.preset.sections.preset-common')

    {{-- Proposal section --}}
    @include('admin.modules.preset.sections.preset-proposal')

    {{-- Job section --}}
    @include('admin.modules.preset.sections.preset-job')

    {{-- Invoice section --}}
    @include('admin.modules.preset.sections.preset-invoice')

    {{-- Service plan section (builds that carry service plans) --}}
    @if($showPlanSection)
        @include('admin.modules.preset.sections.preset-plan')
    @endif

@endsection
