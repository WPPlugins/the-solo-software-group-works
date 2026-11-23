<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/preset-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('admin.layouts.admin-edit')

@section('title', $model->id ? 'Edit Preset' : 'New Preset')

@section('main-content')

    {{-- Header section: name, admin note, priority flag, title template --}}
    <x-tssg.section title="Preset Details" id="tssg-preset-header"
        hint="A preset is a whole proposal, job or invoice saved to start from. Its lines come next, then what each kind of document adds to them. The title template names the document on apply.">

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

    {{-- The lines stand on their own under the details, open, since
         they are what makes a preset a document: inside Common Fields
         they sat behind a section that opens closed. --}}
    <x-tssg.line-item-section
        title="Line Items"
        section-id="tssg-preset-line-items-section"
        ajax-action="tssg_preset_line_item"
        parent-id-name="preset_id"
        :parent-id="(int) $model->id"
        add-label="Line Item"
        :empty="empty($lineItems)"
        :hint="$showPlanSection
            ? 'The lines this preset puts on a proposal or an invoice. Pick an item from the Library on a line, or type one of its own. Rate basis matters on a service plan: Per visit multiplies the rate by the visits in each billing period; Per period bills the amount every period.'
            : 'The lines this preset puts on a proposal or an invoice. Pick an item from the Library on a line, or type one of its own.'"
    >
        @foreach($lineItems as $item)
            <x-tssg.line-item-row
                :item="$item"
                :show-financials="true"
                :show-rate-basis="$showPlanSection"
                :all-rate-bases="true"
                placeholder="e.g. Standard mow" />
        @endforeach
    </x-tssg.line-item-section>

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
