<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/job-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="tssg-notice tssg-notice-warning" id="tssg-deposit-warning"
     style="{{ empty($unpaidDeposit) ? 'display:none' : '' }}">
    @if(!empty($unpaidDeposit))
        Deposit of {{ $unpaidDeposit->formattedTotal() }} has not been paid.
        <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $unpaidDeposit->id)) !!}">
            View deposit invoice
        </a>
    @endif
</div>

<x-tssg.section title="Details">
    <x-slot:titleActions>
        @if($model->reference_number)
            <span class="tssg-ref-inline">{{ $model->reference_number }}</span>
        @endif
    </x-slot:titleActions>

    {{-- On a service the client, contact, lead, dates, plan link and
         jobsite are the manager's or the lead's to change: each
         reaches every visit, other servicers' included
         ($scheduleLocked, set by ServiceEditController only). For
         anyone else they render read-only, and this says why. --}}
    @if($scheduleLocked ?? false)
        <p class="field-hint tssg-schedule-locked-note">Only a manager or this service's lead can change its client, contact, lead, dates, linked proposal or jobsite.</p>
    @endif

    {{-- Title --}}
    <x-tssg.field
        :model="$model"
        name="title"
        label="Title"
        placeholder="e.g. Backyard Landscaping, Monthly Bookkeeping (auto-generates from client if blank)"
    />

    {{-- Client picker. Disabled, it offers no Add New either. --}}
    <x-tssg.select
        :model="$model"
        name="client_id"
        label="Client"
        header="Select Client"
        :options="$clientOptions"
        :searchable="true"
        :add-new-options="$clientAddNew ?? []"
        :disabled="$scheduleLocked ?? false"
    />

    {{-- Contact picker (loads dynamically for commercial clients) --}}
    <div id="tssg-contact-picker-wrap"
         style="{{ ($isCommercial && !empty($contactOptions)) ? '' : 'display:none' }}">
        <div class="field select-field">
            <label for="contact_id"><strong>Attention (Contact)</strong></label>
            <select id="contact_id"
                    name="contact_id"
                    data-field="contact_id"
                    class="widefat autosave-field"
                    @if($scheduleLocked ?? false) disabled @endif>
                <option value="">Select Contact</option>
                @foreach($contactOptions as $cId => $cName)
                    <option value="{{ $cId }}"
                            {{ ($model->contact_id ?? '') == $cId ? 'selected' : '' }}>
                        {{ $cName }}
                    </option>
                @endforeach
            </select>
            <span class="field-hint">Notices for this record are addressed to this contact.</span>
        </div>
    </div>

    {{-- Proposal picker (portable partial) --}}
    @include('admin.modules.job.partials.job-proposal-picker')

    {{-- Assigned to --}}
    <x-tssg.select
        :model="$model"
        name="assigned_to"
        label="Assigned To"
        header="Select User"
        :options="$userOptions"
        :searchable="true"
        :disabled="$scheduleLocked ?? false"
    />

    {{-- Description / Scope --}}
    <x-tssg.textarea
        :model="$model"
        name="description"
        label="Description / Scope"
        placeholder="Describe the work to be performed"
        :rows="6"
    />

    {{-- Dates: projects get due date, services get contract end --}}
    <div class="form-row">
        <div class="form-col">
            <x-tssg.field
                :model="$model"
                name="start_date"
                label="Start Date"
                type="date"
                :autosave="$model->type !== 'service'"
                :disabled="$scheduleLocked ?? false"
            />
        </div>
        <div class="form-col">
            @if($model->type === 'service')
                <x-tssg.field
                    :model="$model"
                    name="contract_end"
                    label="Contract End Date"
                    type="date"
                    :autosave="false"
                    :disabled="$scheduleLocked ?? false"
                />
            @else
                <x-tssg.field
                    :model="$model"
                    name="due_date"
                    label="Due Date"
                    type="date"
                />
            @endif
        </div>
    </div>

    {{-- Contract renewal. One control decides both whether the
         contract renews and by how much; who drives the renewal is
         an account-wide stance set in Settings. The reminder only
         makes sense once a term is chosen, so it rides the same
         toggle (job.js). --}}
    @if($model->type === 'service')
        <x-tssg.select
            :model="$model"
            name="renewal_term"
            label="Contract Renewal"
            :options="$renewalTermOptions"
            hint="How far a renewal pushes the contract end date."
        />

        <p class="field-hint tssg-renewal-settings-link">
            <a class="tssg-link" href="{!! esc_url($renewalSettingsUrl) !!}">
                Choose how renewals happen in Settings &raquo; Billing
            </a>
        </p>

        <div id="tssg-renewal-reminder-wrap"
             style="{{ $serviceRenews ? '' : 'display:none' }}">
            <x-tssg.field
                :model="$model"
                name="contract_end_remind_days"
                label="Renewal reminder (days before contract end)"
                type="number"
                placeholder="30"
                hint="Leave blank to send no renewal reminder."
            />
        </div>
    @endif

    {{-- Jobsite address. A blank jobsite shows the reveal only; the
         card takes its place on click and on any later load once the
         address has content, so what you left open stays open.

         Copying from the client is a one-time fill, not a link: the
         rows stay independent afterwards, so correcting the client
         record never rewrites a jobsite work is already scheduled
         against.

         Locked, the jobsite is one line of text, as on a visit the
         viewer cannot change, so the card's Clear and copy controls
         never render. --}}
    @if($jobsiteAddress && ($scheduleLocked ?? false))
        <div class="field">
            <label class="field-label"><strong>Jobsite</strong></label>
            <span class="tssg-visit-readonly-value">{{ $jobsiteLine ?? '' }}</span>
        </div>
    @elseif($jobsiteAddress)
        <div class="tssg-jobsite-address-wrap">
            <button type="button"
                    class="tssg-reveal-btn"
                    id="tssg-add-jobsite-btn"
                    style="{{ $jobsiteHasContent ? 'display:none' : '' }}">
                <span class="dashicons dashicons-location"></span>
                Add Jobsite Address
            </button>

            <div id="tssg-jobsite-block"
                 style="{{ $jobsiteHasContent ? '' : 'display:none' }}">
                <x-tssg.address-block
                    :address="$jobsiteAddress"
                    :available-roles="['jobsite']"
                    :total-addresses="1"
                    :collapsed="false"
                    prefill-label="Use client address"
                    :prefill-parent-class="$jobsiteParentClass"
                    :prefill-parent-id="$model->id"
                />
            </div>
        </div>
    @endif

</x-tssg.section>
