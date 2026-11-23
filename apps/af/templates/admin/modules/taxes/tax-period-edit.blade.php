<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/tax-period-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The period page (modules/taxes.md 4): one agency's filing period.
    The figures are locked, the journal's while the period is open and
    the row's own once it is filed; under them, once paid, the payment
    and its entry. What is behind it lists the journal's lines on the
    agency's account in the period. The confirmation number and the
    notes autosave through model-save.js against
    TaxPeriod::editableFields(); the return or its confirmation page
    attaches as a staff file. The sidebar's actions are the ones the
    state allows: Mark filed and Record payment open the filing modal,
    Undo payment asks first, Reopen takes a reason (taxes.js). There
    is no trash and no finish button: the fields autosave and a period
    is reopened, never deleted.

    Variables from TaxPeriodEditController::afterModelLoaded():
      $agency, $agencyUrl, $portalUrl, $state, $stateLabel, $dueLabel,
      $isOverdue, $periodDates, $figureRows, $isFrozen, $payment,
      $lines, $filedLabel, $canFile, $canPay, $canUndo, $canReopen,
      $actionHint, $activity
--}}

@extends('admin.layouts.admin-edit')

@section('title', 'Filing period')

@section('edit-hint')
    <x-tssg.page-hint text="One return for one agency. The figures follow the journal until you mark the period filed; after that they stay as filed, and anything that changes later carries forward to the next period." />
@endsection

@section('main-content')

    <div class="tssg-taxes tssg-tax-period">

        <x-tssg.section title="Figures"
            :hint="$isFrozen ? 'As filed. A change to an invoice of this period now carries forward to the next one.' : 'As the journal stands today. They are kept as they are when you mark the period filed.'">
            @include('admin.modules.taxes.partials.tax-period-figures')
        </x-tssg.section>

        <x-tssg.section title="What is behind it" hint="Every line the journal holds on this agency's account in the period.">
            @include('admin.modules.taxes.partials.tax-period-lines')
        </x-tssg.section>

        <x-tssg.section title="Filing" hint="Books records that you filed. It files nothing.">
            @if($filedLabel !== '')
                <p class="tssg-tax-filed-line">{{ $filedLabel }}</p>
                <x-tssg.field :model="$model" name="confirmation" label="Confirmation number" maxlength="100"
                    placeholder="The number the agency gave you" />
            @else
                <p class="tssg-sidebar-empty-state">Not filed yet.</p>
            @endif

            <x-tssg.textarea :model="$model" name="notes" label="Notes" :rows="4"
                placeholder="Anything worth remembering about this return" />
        </x-tssg.section>

        <x-tssg.attachments-section :model="$model"
            title="Attachments"
            hint="The return or its confirmation page. Staff only; nothing here reaches a client." />

    </div>

@endsection

@section('sidebar')

    <x-tssg.info-panel>
        <x-tssg.info-item label="" type="badge" badge-class="tssg-badge-tax-{{ $state }}" :value="$stateLabel" />
        <x-tssg.info-item label="Agency" :value="$agency?->displayTitle() ?? ''" :link="$agencyUrl" />
        <x-tssg.info-item label="Period" :value="$periodDates" />
        <x-tssg.info-item label="Due" :value="$dueLabel" :danger-if="$isOverdue" />
        <x-tssg.info-item label="Filed" type="date" :value="$model->filed_on" />
        <x-tssg.info-item label="Paid" type="date" :value="$model->paid_on" />
    </x-tssg.info-panel>

    <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-tax-period-actions-panel">
        @if($canFile || $canPay)
            <div class="tssg-action-tier">
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-primary tssg-tax-file-btn"
                            data-period-id="{{ $model->id }}"
                            data-mode="{{ $canPay ? 'pay' : 'file' }}">
                        <span class="dashicons {{ $canPay ? 'dashicons-money-alt' : 'dashicons-yes' }}"></span>
                        {{ $canPay ? 'Record payment' : 'Mark filed' }}
                    </button>
                    <span class="field-hint">{{ $canPay ? 'The payment of what this period was filed at.' : 'Keeps the figures as they are today, with the payment if you made it.' }}</span>
                </div>
            </div>
        @endif

        @if($portalUrl !== '')
            <div class="tssg-action-tier">
                <div class="tssg-action-item">
                    <a href="{!! esc_url($portalUrl) !!}" class="tssg-send-btn tssg-btn-secondary" target="_blank" rel="noopener">
                        <span class="dashicons dashicons-external"></span>
                        Open filing site
                    </a>
                    <span class="field-hint">The agency's own site, in a new tab.</span>
                </div>
            </div>
        @endif

        @if($canUndo || $canReopen)
            <div class="tssg-action-tier">
                @if($canUndo)
                    <div class="tssg-action-item">
                        <button type="button"
                                class="tssg-send-btn tssg-btn-danger"
                                id="tssg-tax-undo-payment"
                                data-period-id="{{ $model->id }}">
                            <span class="dashicons dashicons-undo"></span>
                            Undo payment
                        </button>
                        <span class="field-hint">Reverses the payment's entry. The period reads Filed again.</span>
                    </div>
                @endif
                @if($canReopen)
                    <div class="tssg-action-item">
                        <button type="button"
                                class="tssg-send-btn tssg-btn-danger"
                                id="tssg-tax-reopen-open"
                                data-period-id="{{ $model->id }}">
                            <span class="dashicons dashicons-unlock"></span>
                            Reopen
                        </button>
                        <span class="field-hint">Lets the figures follow the journal again, to file the period over.</span>
                    </div>
                @endif
            </div>
        @endif

        @if($actionHint !== '')
            <span class="field-hint">{{ $actionHint }}</span>
        @endif
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($canFile || $canPay)
        @include('admin.modules.taxes.partials.tax-filing-modal')
    @endif
    @if($canReopen)
        @include('admin.modules.taxes.partials.tax-reopen-modal')
    @endif
@endsection
