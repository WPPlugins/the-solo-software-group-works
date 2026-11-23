<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/tax-rate-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The rate page (modules/taxes.md 4), a Works Admin's, read-only for
    a Works Manager (the layout's is-locked state, the account page's
    mould). Details: the name, which autosaves through model-save.js
    against TaxRate::editableFields(), today's percentage, which is the
    sum of the parts in force and never typed, and Make default. Made
    of: each part in force with its agency and the day it began, and
    the moves a part offers (partials.tax-rate-parts); parts that
    start later sit under Starting later and ended ones under Past
    percentages. Archive and Restore are the sidebar's; a rate is
    never trashed. Every action is TaxRateHandler's (taxes.js) and a
    refusal shows in place.

    Variables from TaxRateEditController::afterModelLoaded():
      $canEdit, $isLocked, $isArchived, $percentLabel, $currentParts,
      $comingParts, $pastParts, $canAddPart, $canDefault, $canArchive,
      $canRestore, $agencyOptions, $fromDefault, $today, $activity
--}}

@extends('admin.layouts.admin-edit')

@section('title', 'Rate')

@section('edit-hint')
    <x-tssg.page-hint text="A named rate an invoice charges. It is made of parts, one per agency the tax is paid to; a percentage that changes gets a new part from a date, so every invoice already issued keeps what it charged." />
@endsection

@section('main-content')

    <div class="tssg-taxes tssg-tax-rate" data-rate-id="{{ $model->id }}">

        <x-tssg.section title="Details" hint="The name is what you pick on an invoice. It never shows to a client.">
            <div class="form-row">
                <div class="form-col">
                    <x-tssg.field :model="$model" name="name" label="Name" maxlength="100" :required="true" />
                </div>
                <div class="form-col">
                    <div class="field">
                        <label>Percentage</label>
                        <p class="tssg-tax-rate-percent">{{ $percentLabel }}</p>
                        <span class="field-hint">Today's sum of the parts below.</span>
                    </div>
                </div>
            </div>

            <div class="tssg-tax-rate-default">
                @if($model->isDefault())
                    <span class="tssg-badge tssg-badge-tax-default">Default</span>
                    <span class="field-hint">New invoices start at this rate.</span>
                @elseif($canDefault)
                    <button type="button" class="tssg-btn tssg-btn-secondary" id="tssg-tax-rate-default-btn" data-rate-id="{{ $model->id }}">Make default</button>
                    <span class="field-hint">New invoices then start at this rate.</span>
                @else
                    <span class="field-hint">Not the default rate.</span>
                @endif
            </div>
        </x-tssg.section>

        <x-tssg.section title="Made of" hint="One part per agency. The parts in force today add up to the percentage.">
            @include('admin.modules.taxes.partials.tax-rate-parts', ['parts' => $currentParts, 'empty' => 'No part is in force today.'])

            @if($canAddPart)
                <div class="tssg-btn-row">
                    <button type="button" class="tssg-btn tssg-btn-secondary" id="tssg-tax-part-add-btn">Add a part</button>
                </div>
            @endif

            @if($comingParts !== [])
                <p class="tssg-taxes-subhead">Starting later</p>
                @include('admin.modules.taxes.partials.tax-rate-parts', ['parts' => $comingParts, 'empty' => ''])
            @endif

            @if($pastParts !== [])
                <p class="tssg-taxes-subhead">Past percentages</p>
                @include('admin.modules.taxes.partials.tax-rate-parts', ['parts' => $pastParts, 'empty' => ''])
            @endif
        </x-tssg.section>

    </div>

@endsection

@section('sidebar')

    <x-tssg.info-panel>
        @if($isArchived)
            <x-tssg.info-item label="" type="badge" badge-class="tssg-badge-archived" value="Archived" />
        @elseif($model->isDefault())
            <x-tssg.info-item label="" type="badge" badge-class="tssg-badge-tax-default" value="Default" />
        @endif
        <x-tssg.info-item label="Percentage" :value="$percentLabel" />
        <x-tssg.info-item label="Parts in force" :value="(string) count($currentParts)" />
        <x-tssg.info-item label="Created" type="date" :value="$model->created_at" />
        <x-tssg.info-item label="Archived" type="date" :value="$model->archived_at" />
    </x-tssg.info-panel>

    <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-tax-rate-actions-panel">
        <div class="tssg-action-tier">
            @if($canArchive)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-danger"
                            id="tssg-tax-rate-archive-btn"
                            data-rate-id="{{ $model->id }}">
                        <span class="dashicons dashicons-archive"></span>
                        Archive
                    </button>
                    <span class="field-hint">Takes the rate off the invoice's list. Invoices that already charged it keep it.</span>
                </div>
            @elseif($canRestore)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-primary"
                            id="tssg-tax-rate-restore-btn"
                            data-rate-id="{{ $model->id }}">
                        <span class="dashicons dashicons-undo"></span>
                        Restore
                    </button>
                    <span class="field-hint">Puts the rate back on the invoice's list.</span>
                </div>
            @else
                <span class="field-hint">You can view this rate. A Works Admin changes it.</span>
            @endif
        </div>
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($canAddPart)
        @include('admin.modules.taxes.partials.tax-part-modal')
        @include('admin.modules.taxes.partials.tax-part-change-modal')
        @include('admin.modules.taxes.partials.tax-part-end-modal')
    @endif
@endsection
