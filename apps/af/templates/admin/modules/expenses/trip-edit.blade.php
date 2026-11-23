<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/trip-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The trip editor (modules/expenses.md 4). Every field autosaves
    through model-save.js against MileageTrip::editableFields(). The
    date carries the ledger's rules (books-dates.js); the rate in force
    on the date reads under Total miles, with the amount once there
    are miles (expenses.js over tssg_af_mileage_rate); Total miles is
    always the whole trip, and Round trip doubles the figure in it
    once and says each way; Client fills Job and opens Billable. A new trip is a draft until it has miles: the warning
    banner and the Done prompt say so once a detail has been saved
    without them.

    Variables from TripEditController::afterModelLoaded():
      $isDraft, $hasDetails, $isLocked, $lockNote, $today,
      $firstOpenDay, $latestDate, $booksStart, $booksStartLabel,
      $latestLabel, $lockDateLabel, $rateLabel, $eachWay,
      $driverOptions, $canPickDriver, $clientOptions, $jobOptions,
      $hasParty, $isBilled, $billedNote, $postingAction, $related,
      $activity
--}}

@extends('admin.layouts.admin-edit')

@section('title', $isDraft ? 'New trip' : 'Edit trip')

@section('edit-hint')
    <x-tssg.page-hint text="Miles driven for the business. The trip is counted once it has miles, and posts when you leave this page at the rate in force on its date." />
    <div class="tssg-notice tssg-notice-warning tssg-document-unfinished"
         id="tssg-document-unfinished"
         data-draft="{{ $isDraft ? '1' : '0' }}"
         @if(!($isDraft && $hasDetails)) hidden @endif>
        <p>This trip isn't logged until it has miles.</p>
    </div>
    @if($lockNote !== '')
        <div class="tssg-notice tssg-notice-warning">
            <p>{{ $lockNote }}</p>
        </div>
    @endif
@endsection

@section('main-content')

    <x-tssg.section title="Trip" hint="When, how far, and what for.">

        <div class="form-row">
            <div class="form-col">
                <div class="field text-field">
                    <label for="trip_date" class="field-label"><strong>Date</strong></label>
                    <input type="date"
                           id="trip_date"
                           name="trip_date"
                           class="widefat autosave-field"
                           data-field="trip_date"
                           data-books-date="trip"
                           value="{{ $model->trip_date }}"
                           min="{{ $firstOpenDay }}"
                           max="{{ $latestDate }}"
                           data-today="{{ $today }}"
                           data-books-start="{{ $booksStart }}"
                           data-books-start-label="{{ $booksStartLabel }}"
                           data-latest-label="{{ $latestLabel }}"
                           aria-describedby="tssg-trip-date-hint">
                    <span class="field-hint tssg-books-date-hint" id="tssg-trip-date-hint" aria-live="polite" hidden></span>
                    @if($lockDateLabel !== '')
                        <span class="field-hint">The books are locked through {{ $lockDateLabel }}; the first open day is {{ $firstOpenDay }}.</span>
                    @endif
                </div>
            </div>
            <div class="form-col">
                <x-tssg.input-number :model="$model" name="miles" label="Total miles"
                    :min="0" :max="9999999.9" :step="0.1" placeholder="0.0" />
                <span class="field-hint tssg-trip-rate" id="tssg-trip-rate" aria-live="polite">{{ $rateLabel }}</span>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <x-tssg.toggle-switch name="round_trip" :model="$model" label="Round trip"
                    hint="Type one way's miles, then switch this on: Total miles doubles once and holds the whole trip. Switching it off halves it back." />
                <span class="field-hint tssg-trip-each-way" id="tssg-trip-each-way" @if($eachWay === '') hidden @endif>{{ $eachWay }}</span>
            </div>
            <div class="form-col">
                <x-tssg.field :model="$model" name="vehicle" label="Vehicle" placeholder="e.g. The F-150"
                    hint="Which vehicle, for the mileage log." />
            </div>
        </div>

        <x-tssg.field :model="$model" name="purpose" label="Purpose" placeholder="e.g. Client visit" />

        <div class="form-row">
            <div class="form-col">
                <x-tssg.field :model="$model" name="from_place" label="From" placeholder="e.g. Office" />
            </div>
            <div class="form-col">
                <x-tssg.field :model="$model" name="to_place" label="To" placeholder="e.g. Mt Pleasant" />
            </div>
        </div>

        <x-tssg.select :model="$model" name="driver_user_id" label="Driver"
            :options="$driverOptions"
            :searchable="true"
            :disabled="!$canPickDriver"
            :hint="$canPickDriver ? 'Who drove. A trip is reimbursed to its driver.' : 'Your own trips.'" />

    </x-tssg.section>

    <x-tssg.section title="Client" hint="The client and job it was for, when it was for one.">

        <div class="form-row">
            <div class="form-col">
                <x-tssg.select :model="$model" name="client_ref" label="Client"
                    :options="$clientOptions"
                    header="Find a client"
                    remote-action="tssg_af_party_search"
                    :remote-min="2"
                    empty-text="Type two or more letters to find a client"
                    :disabled="$isBilled" />
            </div>
            <div class="form-col">
                <x-tssg.select :model="$model" name="job_ref" label="Job"
                    :options="$jobOptions"
                    header="No job (optional)"
                    :disabled="$isBilled || $clientOptions === []" />
            </div>
        </div>

        <div id="tssg-expense-billable" @if(!$hasParty) hidden @endif>
            <x-tssg.toggle-switch name="billable" :model="$model" label="Billable"
                :disabled="$isBilled"
                :disabled-reason="$billedNote"
                hint="Marks the trip for the client's next invoice." />
        </div>

    </x-tssg.section>

@endsection

@section('sidebar')

    @include('admin.modules.expenses.partials.posting-panel')

    @if($isDraft)
        @include('admin.modules.expenses.partials.document-discard-panel', ['noun' => 'trip'])
    @endif

    <x-tssg.sidebar-panel title="Related" id="tssg-trip-related" description="Who it was for.">
        @if($related['client'] !== '')
            <div class="tssg-info-grid">
                <x-tssg.info-item label="Client" :value="$related['client']" :link="$related['clientUrl']" />
                @if($related['job'] !== '')
                    <x-tssg.info-item label="Job" :value="$related['job']" :full-width="true" />
                @endif
                @if($related['invoice'] !== '')
                    <x-tssg.info-item label="Billed on" :value="$related['invoice']" :link="$related['invoiceUrl']" :full-width="true" />
                @endif
            </div>
        @else
            <p class="tssg-sidebar-empty-state">No client yet.</p>
        @endif
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($isDraft)
        @include('admin.modules.expenses.partials.document-unnamed-modal', [
            'kind'          => 'trip',
            'discardAction' => 'tssg_af_trip_discard',
            'idName'        => 'trip_id',
            'modalTitle'    => "This trip isn't logged",
            'modalMessage'  => 'A trip is logged once it has miles. Add them to keep what you\'ve entered, or discard this trip.',
            'keepLabel'     => 'Add miles',
        ])
    @endif
@endsection
