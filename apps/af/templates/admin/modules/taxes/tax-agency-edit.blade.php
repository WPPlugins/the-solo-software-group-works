<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/tax-agency-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The agency page (modules/taxes.md 4), a Works Admin's, read-only
    for a Works Manager (the layout's is-locked state, the account
    page's mould). Every field autosaves through model-save.js against
    TaxAgency::editableFields(): a new name reaches the sub-account,
    and a new cadence or due day rebuilds the periods not yet filed.
    The sidebar shows the sub-account with its balance, the rates the
    agency is part of and its next periods. Archive asks first and
    shows a refusal in place; Restore posts (taxes.js). An agency is
    never trashed.

    Variables from TaxAgencyEditController::afterModelLoaded():
      $canEdit, $isLocked, $isArchived, $cadenceOptions, $accountName,
      $accountUrl, $balance, $rates, $periods, $periodsUrl,
      $canArchive, $canRestore, $activity
--}}

@extends('admin.layouts.admin-edit')

@section('title', 'Agency')

@section('edit-hint')
    <x-tssg.page-hint text="Who a sales tax is paid to. Books keeps what you owe each agency in its own account and builds its filing periods from how often you file." />
@endsection

@section('main-content')

    <div class="tssg-taxes tssg-tax-agency">

        <x-tssg.section title="Details" hint="How the agency reads on a return's period, and when its returns are due.">

            <x-tssg.field :model="$model" name="name" label="Name" maxlength="150" :required="true" />

            <div class="form-row">
                <div class="form-col">
                    <x-tssg.select :model="$model" name="cadence" label="How often you file"
                        :options="$cadenceOptions"
                        hint="Changing it rebuilds the periods you have not filed yet. Filed periods stay as they are." />
                </div>
                <div class="form-col">
                    <x-tssg.field :model="$model" name="due_day" label="Due day" type="number" min="1" max="31"
                        hint="The day of the following month a return is due. Books does not move it for a weekend or a holiday; the agency's own rule does." />
                </div>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <x-tssg.field :model="$model" name="registration" label="Registration number" maxlength="100"
                        hint="Your account with the agency, for reference." />
                </div>
                <div class="form-col">
                    <x-tssg.field :model="$model" name="portal_url" label="Filing site" type="url" placeholder="https://"
                        hint="Opened in a new tab by Open filing site on a period." />
                </div>
            </div>

        </x-tssg.section>

        <x-tssg.section title="Notes">
            <x-tssg.textarea :model="$model" name="notes" label="Notes" :rows="4"
                placeholder="Anything worth remembering about filing with this agency" />
        </x-tssg.section>

    </div>

@endsection

@section('sidebar')

    <x-tssg.info-panel>
        @if($isArchived)
            <x-tssg.info-item label="" type="badge" badge-class="tssg-badge-archived" value="Archived" />
        @endif
        <x-tssg.info-item label="Account" :value="$accountName" :link="$accountUrl" />
        <x-tssg.info-item label="Balance" :value="$balance" />
        <x-tssg.info-item label="Files" :value="$model->cadenceLabel()" />
        <x-tssg.info-item label="Created" type="date" :value="$model->created_at" />
        <x-tssg.info-item label="Archived" type="date" :value="$model->archived_at" />
    </x-tssg.info-panel>

    <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-tax-agency-actions-panel">
        <div class="tssg-action-tier">
            @if($canArchive)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-danger"
                            id="tssg-tax-agency-archive-btn"
                            data-agency-id="{{ $model->id }}">
                        <span class="dashicons dashicons-archive"></span>
                        Archive
                    </button>
                    <span class="field-hint">For an agency you no longer file with. Its periods and history stay.</span>
                </div>
            @elseif($canRestore)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-primary"
                            id="tssg-tax-agency-restore-btn"
                            data-agency-id="{{ $model->id }}">
                        <span class="dashicons dashicons-undo"></span>
                        Restore
                    </button>
                    <span class="field-hint">Puts the agency and its account back in the pickers.</span>
                </div>
            @else
                <span class="field-hint">You can view this agency. A Works Admin changes it.</span>
            @endif
        </div>
    </x-tssg.sidebar-panel>

    <x-tssg.sidebar-panel title="Rates" id="tssg-tax-agency-rates-panel">
        @if($rates === [])
            <p class="tssg-sidebar-empty-state">No rate in force pays this agency.</p>
        @else
            <ul class="tssg-taxes-lines">
                @foreach($rates as $rate)
                    <li>
                        <a class="tssg-link" href="{!! esc_url($rate['url']) !!}">{{ $rate['name'] }}</a>
                        <span class="tssg-taxes-amount">{{ $rate['share'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-tssg.sidebar-panel>

    <x-tssg.sidebar-panel title="Next periods" id="tssg-tax-agency-periods-panel">
        @if($periods === [])
            <p class="tssg-sidebar-empty-state">Nothing to file or pay.</p>
        @else
            <ul class="tssg-taxes-lines">
                @foreach($periods as $period)
                    <li>
                        <a class="tssg-link" href="{!! esc_url($period['url']) !!}">{{ $period['label'] }}</a>
                        <span class="tssg-taxes-amount {{ $period['overdue'] ? 'is-overdue' : '' }}">{{ $period['due'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        <p class="tssg-taxes-panel-foot"><a class="tssg-link" href="{!! esc_url($periodsUrl) !!}">Every period</a></p>
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection
