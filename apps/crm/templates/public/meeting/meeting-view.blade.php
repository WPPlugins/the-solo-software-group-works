<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/meeting/meeting-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Client-facing meeting request page.

    Shows meeting details and offers accept, reject, or
    propose alternative time actions. Each submits a POST
    to MeetingViewController.

    Variables (from MeetingViewController):
        $meeting     -- Meeting model
        $client      -- AbstractClient (nullable)
        $token       -- public access token
        $nonceField  -- hidden nonce input, bound to the token
        $companyName -- from layout
        $error       -- validation error string (optional)
--}}

@extends('public.layouts.public')

@section('title', $meeting->title ?? 'Meeting Request')

@section('content')

<div class="mv-wrapper">

    {{-- Header --}}
    <div class="mv-header">
        <span class="mv-from">{{ $companyName }}</span>
        <h1 class="mv-title">{{ $meeting->title ?? 'Meeting Request' }}</h1>
    </div>

    {{-- Meeting details card --}}
    <div class="mv-card">

        <div class="mv-detail">
            <span class="mv-label">Date</span>
            <span class="mv-value">{{ $meeting->formattedDate() ?: 'To be determined' }}</span>
        </div>

        @if($meeting->formattedTime())
            <div class="mv-detail">
                <span class="mv-label">Time</span>
                <span class="mv-value">{{ $meeting->formattedTime() }}</span>
            </div>
        @endif

        @if($meeting->durationLabel())
            <div class="mv-detail">
                <span class="mv-label">Duration</span>
                <span class="mv-value">{{ $meeting->durationLabel() }}</span>
            </div>
        @endif

        @if($meeting->location)
            <div class="mv-detail">
                <span class="mv-label">Location</span>
                <span class="mv-value">{{ $meeting->location }}</span>
            </div>
        @endif

        @if($meeting->description)
            <div class="mv-description">
                <span class="mv-label">Details</span>
                <p class="mv-desc-text">{{ $meeting->description }}</p>
            </div>
        @endif

    </div>

    {{-- Error message --}}
    @if(!empty($error))
        <div class="mv-error">{{ $error }}</div>
    @endif

    {{-- Rescheduled notice --}}
    @if($meeting->isRescheduled())
        <div class="mv-notice mv-notice-rescheduled">
            <span class="mv-proposed-label">You proposed an alternative time</span>
            <span class="mv-proposed-value">
                {{ $meeting->formattedClientDate() }}@if($meeting->formattedClientTime()) at {{ $meeting->formattedClientTime() }}@endif
            </span>
            <span class="mv-proposed-wait">Waiting for a response.</span>
        </div>
    @endif

    {{-- Action forms (only if pending) --}}
    @if($meeting->isPending())

        {{-- Accept --}}
        <form method="POST" class="mv-action-form">
            {{ $nonceField }}
            <input type="hidden" name="meeting_action" value="accept">
            <button type="submit" class="mv-btn mv-btn-accept">
                Accept Meeting
            </button>
        </form>

        {{-- Reject --}}
        <details class="mv-reject-section">
            <summary class="mv-btn mv-btn-reject">Decline</summary>
            <form method="POST" class="mv-reject-form">
                {{ $nonceField }}
                <input type="hidden" name="meeting_action" value="reject">
                <textarea name="reject_reason"
                          class="mv-textarea"
                          rows="3"
                          placeholder="Reason (optional)"
                          maxlength="5000"></textarea>
                <button type="submit" class="mv-btn mv-btn-reject-confirm">
                    Confirm Decline
                </button>
            </form>
        </details>

        {{-- Reschedule --}}
        <details class="mv-reschedule-section">
            <summary class="mv-btn mv-btn-reschedule">Propose Alternative</summary>
            <form method="POST" class="mv-reschedule-form">
                {{ $nonceField }}
                <input type="hidden" name="meeting_action" value="reschedule">
                <div class="mv-reschedule-fields">
                    <div class="mv-reschedule-field">
                        <label for="mv-alt-date">Preferred Date</label>
                        <input type="date"
                               id="mv-alt-date"
                               name="client_proposed_date"
                               @if(!empty($minDate)) min="{{ $minDate }}" @endif
                               required>
                    </div>
                    <div class="mv-reschedule-field">
                        <label for="mv-alt-time">Preferred Time</label>
                        <input type="time"
                               id="mv-alt-time"
                               name="client_proposed_time">
                    </div>
                </div>
                <button type="submit" class="mv-btn mv-btn-reschedule-confirm">
                    Send Alternative Time
                </button>
            </form>
        </details>

    @endif

    {{-- Footer --}}
    @if(!empty($companyName))
        <div class="mv-footer">{{ $companyName }}</div>
    @endif

</div>

@endsection
