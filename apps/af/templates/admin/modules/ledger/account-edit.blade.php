<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/account-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The account page (modules/ledger.md 4). Every field autosaves
    through model-save.js against Account::editableFields(); the type
    select is disabled once a line has posted, and the subtype and
    parent selects follow the type through the maps they carry
    (ledger.js). A new account is a draft until it has a name: the
    warning banner and the Done prompt (ledger.js) say so once a
    detail has been saved without one. The parent picker is a
    searchable select whose first row creates an account of the same
    type through the quick-add modal (ledger.js, TSSGSearchable's
    event rows). Archive and Restore post to AccountHandler from the
    Actions panel; an archived account, and the page for a Works
    Manager, is locked for editing and keeps its sidebar live, as the
    layout's is-locked state does.

    Variables from AccountEditController::afterModelLoaded():
      $canEdit, $isDraft, $hasDetails, $parentAddNew, $hasLines,
      $lineCount, $typeOptions, $subtypeOptions, $subtypesJson,
      $typeLabelsJson, $typeNounsJson, $parentOptions, $parentsJson,
      $balance, $familyBalance (with the sub-accounts, '' without
      any), $recentLines, $ledgerReportUrl, $activity, $canArchive, $canRestore,
      $isLocked, $typeHint, $unappliedDeposits (a list on the Customer
      Deposits account, null on any other)
--}}

@extends('admin.layouts.admin-edit')

@section('title', $isDraft ? 'New account' : 'Edit account')

@section('edit-hint')
    <x-tssg.page-hint text="An account of the chart. Its type is fixed once lines post to it. An account you no longer use is archived and keeps its history." />
    <div class="tssg-notice tssg-notice-warning tssg-account-unnamed"
         id="tssg-account-unnamed"
         data-draft="{{ $isDraft ? '1' : '0' }}"
         @if(!($isDraft && $hasDetails)) hidden @endif>
        <p>This account isn't on the chart until it has a name. Unnamed accounts are discarded after {{ \TSSG\Works\Settings\Settings::draftWindow() }}.</p>
    </div>
@endsection

@section('main-content')

    <x-tssg.section title="Account" hint="Its name, code and place in the chart.">

        <div class="form-row">
            <div class="form-col">
                <x-tssg.field :model="$model" name="name" label="Name" placeholder="e.g. Fuel" :required="true" />
            </div>
            <div class="form-col">
                <x-tssg.field :model="$model" name="code" label="Code" placeholder="Optional"
                    hint="A short code for reports that sort by it." />
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <x-tssg.select :model="$model" name="type" label="Type"
                    :options="$typeOptions"
                    :disabled="$hasLines || $model->isSystem()"
                    :hint="$typeHint" />
            </div>
            <div class="form-col">
                <x-tssg.select :model="$model" name="subtype" label="Subtype"
                    :options="$subtypeOptions"
                    :disabled="$model->isSystem()"
                    hint="Where this account sits within its group on reports."
                    data-subtypes="{{ $subtypesJson }}" />
            </div>
        </div>

        <x-tssg.select :model="$model" name="parent_id" label="Parent account"
            :options="$parentOptions"
            header="None"
            :searchable="true"
            :add-new-options="$parentAddNew"
            hint="One level: a sub-account sits under an account of the same type."
            data-parents="{{ $parentsJson }}" />

        <x-tssg.checkbox :model="$model" name="is_contra" label="Contra account"
            hint="Reports inside its type with the opposite sign, as Discounts Given does under Income." />

        <x-tssg.field :model="$model" name="tax_line" label="Tax line" placeholder="Optional"
            hint="The Schedule C line the account reports on." />

        <x-tssg.textarea :model="$model" name="description" label="Description" :rows="3"
            placeholder="What belongs in this account" />

    </x-tssg.section>

@endsection

@section('sidebar')

    <x-tssg.info-panel>
        @if($model->isSystem())
            <x-tssg.info-item label="" type="badge" badge-class="tssg-badge-system" value="System" />
        @endif
        @if($model->isArchived())
            <x-tssg.info-item label="" type="badge" badge-class="tssg-badge-archived" value="Archived" />
        @endif
        <x-tssg.info-item label="Type" :value="$model->typeLabel()" />
        <x-tssg.info-item label="Subtype" :value="$model->subtypeLabel()" />
        <x-tssg.info-item label="Balance" :value="$balance" />
        @if($familyBalance !== '')
            <x-tssg.info-item label="With sub-accounts" :value="$familyBalance" />
        @endif
        <x-tssg.info-item label="Journal lines" :value="(string) $lineCount" />
        <x-tssg.info-item label="Created" type="date" :value="$model->created_at" />
        <x-tssg.info-item label="Archived" type="date" :value="$model->archived_at" />
    </x-tssg.info-panel>

    <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-account-actions-panel">
        <div class="tssg-action-tier">
            @if($canArchive)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-danger tssg-ledger-archive-btn"
                            data-account-id="{{ $model->id }}">
                        <span class="dashicons dashicons-archive"></span>
                        Archive Account
                    </button>
                    <span class="field-hint">Takes the account off the chart's live list and out of every picker once its balance is zero. Its lines and history stay.</span>
                </div>
            @elseif($canRestore)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-primary tssg-ledger-restore-btn"
                            data-account-id="{{ $model->id }}">
                        <span class="dashicons dashicons-undo"></span>
                        Restore Account
                    </button>
                    <span class="field-hint">Puts the account back on the live chart.</span>
                </div>
            @elseif(!$canEdit)
                <span class="field-hint">You can view this account. A Works Admin edits the chart.</span>
            @else
                <span class="field-hint">Books posts to this account automatically, so it can't be archived. You can still rename it.</span>
            @endif
        </div>
    </x-tssg.sidebar-panel>

    @if($unappliedDeposits !== null)
        @include('admin.modules.ledger.partials.account-unapplied-deposits', ['deposits' => $unappliedDeposits])
    @endif

    <x-tssg.sidebar-panel title="Recent lines" description="The last ten lines posted to this account.">
        @forelse($recentLines as $line)
            <div class="tssg-ledger-line">
                <a class="tssg-ledger-line-ref tssg-activity-link" href="{!! esc_url(admin_url('admin.php?page=tssg-journal-view&id=' . $line['entry_id'])) !!}">{{ $line['reference'] }}</a>
                <span class="tssg-ledger-line-date">{{ $line['date'] }}</span>
                <span class="tssg-ledger-line-amount">{{ $line['side'] }} {{ $line['amount']->toDecimal() }}</span>
                @if($line['description'] !== '')
                    <span class="tssg-ledger-line-desc">{{ $line['description'] }}</span>
                @endif
            </div>
        @empty
            <p class="tssg-sidebar-empty-state">No lines yet.</p>
        @endforelse
        @if($ledgerReportUrl !== '')
            <p class="tssg-report-links">
                <a class="tssg-link" href="{!! esc_url($ledgerReportUrl) !!}">Open the General Ledger for this account</a>
            </p>
        @endif
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($isDraft)
        @include('admin.modules.ledger.partials.account-unnamed-modal')
    @endif
    @if($canEdit)
        @include('admin.modules.ledger.partials.account-quick-add-modal')
    @endif
@endsection
