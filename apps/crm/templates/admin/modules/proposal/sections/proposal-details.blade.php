<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Locked banner. Names the invoices acceptance raised so the
     billing is one tap away from the record that created it. --}}
@if($isLocked)
    <div class="tssg-notice tssg-notice-info tssg-proposal-locked-notice">
        <p class="tssg-locked-line">
            This proposal has been accepted by the client and cannot be edited.
        </p>

        @if(!empty($acceptedInvoices))
            <p class="tssg-locked-billing">
                <span class="tssg-locked-billing-label">Billing created:</span>
                @foreach($acceptedInvoices as $acceptedInvoice)
                    <a href="{!! esc_url($acceptedInvoice['url']) !!}"
                       class="tssg-locked-billing-link">
                        {{ $acceptedInvoice['kind'] }} {{ $acceptedInvoice['label'] }}
                    </a>
                @endforeach
            </p>
        @endif

        {{-- Service plans: the service acceptance provisioned. --}}
        @if(!empty($servicePanel['service']))
            <p class="tssg-locked-billing">
                <span class="tssg-locked-billing-label">Service created:</span>
                <a href="{!! esc_url($servicePanel['service_url']) !!}"
                   class="tssg-locked-billing-link">
                    {{ $servicePanel['service_label'] }}
                </a>
            </p>
        @endif
    </div>
@endif

{{-- Addendum banner --}}
@if($model->isAddendum() && $parentProposal)
    <div class="tssg-addendum-banner">
        <span class="tssg-addendum-badge">Change Order</span>
        {{ $formattedVersion }} Addendum for
        <a href="{!! esc_url($parentProposal->adminEditUrl()) !!}">
            {{ $parentProposal->reference_number ?? ('original ' . strtolower($parentProposal->typeLabel())) }}
        </a>
    </div>
@endif

{{-- Converted from banner --}}
@if($model->converted_from_id && $convertedFrom)
    <div class="tssg-notice tssg-notice-info">
        Converted from {{ $convertedFromNoun }}
        <a href="{!! esc_url($convertedFrom->adminEditUrl()) !!}">
            {{ ($convertedFrom->reference_number ?? null) ?: ('#' . $model->converted_from_id) }}
        </a>
    </div>
@endif

<x-tssg.section title="Details">
    <x-slot:titleActions>
        @if($model->reference_number)
            <span class="tssg-ref-inline">{{ $model->reference_number }}</span>
        @endif
    </x-slot:titleActions>

    {{-- Title --}}
    <x-tssg.field
        :model="$model"
        name="title"
        label="Title"
        placeholder="e.g. Website Redesign Quote (auto-generates from client if blank)"
    />

    {{-- Client picker --}}
    <x-tssg.select
        :model="$model"
        name="client_id"
        label="Client"
        header="Select Client"
        :options="$clientOptions"
        :searchable="true"
        :add-new-options="$clientAddNew ?? []"
        :disabled="$clientLocked"
    />

    {{-- Contact picker (loads dynamically for commercial clients) --}}
    <div id="tssg-contact-picker-wrap"
         style="{{ ($isCommercial && !empty($contactOptions)) ? '' : 'display:none' }}">
        <div class="field select-field">
            <label for="contact_id"><strong>Attention (Contact)</strong></label>
            <select id="contact_id"
                    name="contact_id"
                    data-field="contact_id"
                    class="widefat autosave-field">
                <option value="">Select Contact</option>
                @foreach($contactOptions as $cId => $cName)
                    <option value="{{ $cId }}"
                            {{ ($model->contact_id ?? '') == $cId ? 'selected' : '' }}>
                        {{ $cName }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- Personal note --}}
    <x-tssg.textarea
        :model="$model"
        name="personal_note"
        label="Personal Note"
        placeholder="A personal message to the client shown at the top of the proposal"
        :rows="3"
    />

    {{-- Dates --}}
    <div class="form-row">
        <div class="form-col">
            <x-tssg.field
                :model="$model"
                name="start_date"
                label="Start Date"
                type="date"
            />
        </div>
        <div class="form-col">
            <x-tssg.field
                :model="$model"
                name="end_date"
                label="End Date"
                type="date"
            />
        </div>
    </div>

    {{-- Date range hint (computed by controller, updated via JS on change) --}}
    <div class="tssg-date-range-hint" id="tssg-date-range-hint">
        {{ $dateRangeHint ?? '' }}
    </div>

    {{-- Description / Scope --}}
    <x-tssg.textarea
        :model="$model"
        name="description"
        label="Description / Scope"
        placeholder="Describe the work to be performed"
        :rows="6"
    />
</x-tssg.section>
