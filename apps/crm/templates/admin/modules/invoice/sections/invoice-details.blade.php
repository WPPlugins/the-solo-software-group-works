<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Variables from InvoiceEditController::afterModelLoaded():
      $model            (Invoice)
      $clientOptions    (array)
      $contactOptions   (array)
      $userOptions      (array)
      $proposalOptions  (array)
      $parentInvoice    (Invoice|null)
      $linkedProposal   (AbstractProposal|null)
      $isCommercial     (bool)
      $isLocked         (bool)
      $statusLabelLower (string)
      $carriedInto      (array|null)  reference, url, amount: the invoice carrying this one's balance
      $dueDatePreset    (string)
--}}

{{-- Terminal status banner --}}
@if($isLocked)
    <div class="tssg-notice tssg-notice-info">
        This invoice is {{ $statusLabelLower }} and cannot be edited.
    </div>
@endif

{{-- Carried balance banner: the later invoice the balance moved to --}}
@if(!empty($carriedInto))
    <div class="tssg-notice tssg-notice-info">
        {{ $carriedInto['amount'] }} of this invoice's balance is carried on
        <a href="{!! esc_url($carriedInto['url']) !!}">{{ $carriedInto['reference'] }}</a>,
        where the client pays it. It comes back here if that invoice is trashed or loses its Previous Balance line.
    </div>
@endif

{{-- Deposit banner --}}
@if($model->isDeposit() && $parentInvoice)
    <div class="tssg-notice tssg-notice-info">
        This is a deposit invoice for
        <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $parentInvoice->id)) !!}">
            {{ $parentInvoice->reference_number }}
        </a>.
    </div>
@endif

{{-- Linked proposal banner --}}
@if($linkedProposal)
    <div class="tssg-notice tssg-notice-info">
        Imported from
        <a href="{!! esc_url($linkedProposal->adminEditUrl()) !!}">
            {{ $linkedProposal->reference_number ?: ($linkedProposal->typeLabel() . ' #' . $linkedProposal->id) }}
        </a>
    </div>
@endif

{{-- Unpaid deposit warning --}}
@if(!empty($unpaidDeposit))
    <div class="tssg-notice tssg-notice-warning">
        Deposit of {{ $unpaidDeposit->formattedTotal() }} is not yet paid.
        <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $unpaidDeposit->id)) !!}">
            View deposit invoice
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
        placeholder="e.g. Website Redesign Invoice (auto-generates from client if blank)"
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

    {{-- Proposal picker. The header renders the empty option the
         combobox surfaces as a Clear row, so a link made in error can
         be undone; a terminal invoice disables the field instead. --}}
    <x-tssg.select
        :model="$model"
        name="proposal_id"
        label="Linked Proposal"
        header="Select Proposal"
        :options="$proposalOptions"
        :searchable="true"
        :empty-text="$proposalEmptyText ?? null"
        :add-new-options="$proposalAddNew ?? []"
        hint="Selecting a proposal will auto-import its line items"
    />

    {{-- Personal note --}}
    <x-tssg.textarea
        :model="$model"
        name="personal_note"
        label="Personal Note"
        placeholder="A personal message to the client shown at the top of the invoice"
        :rows="3"
    />

    {{-- Issue date + Due date preset --}}
    <div class="form-row">
        <div class="form-col">
            <x-tssg.field
                :model="$model"
                name="issue_date"
                label="Issue Date"
                type="date"
            />
        </div>
    </div>

    <x-tssg.due-date-preset
        :model="$model"
        :preset="$dueDatePreset"
    />
</x-tssg.section>
