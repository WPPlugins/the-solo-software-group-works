<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/meeting/meeting-responded.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Confirmation page shown after a client responds to
    a meeting request (accept, reject, reschedule), or
    when revisiting a meeting that was already answered
    or cancelled.

    After a reschedule, the proposed alternative is echoed
    in a styled block so the client can confirm what they
    submitted.

    Variables (from MeetingViewController):
        $title    -- page title
        $heading  -- card heading
        $message  -- card message
        $success  -- bool (green or red icon)
        $meeting  -- Meeting model (optional)
        $showIcs  -- show "Add to Calendar" button (optional)
        $icsUrl   -- the button's .ics download link (with $showIcs)
        $companyName -- from layout
--}}

@extends('public.layouts.public')

@section('title', $title ?? 'Meeting')

@section('bodyClass', 'tssg-public tssg-public-result')

@section('content')

    <div class="mv-result-stack">

        @include('public.partials.result-card', [
            'icon'      => $success ? '✓' : '✗',
            'iconClass' => $success ? 'success' : 'error',
            'heading'   => $heading,
            'message'   => $message,
        ])

        @if(!empty($meeting) && $meeting->isRescheduled() && $meeting->formattedClientDate())
            <div class="mv-proposed">
                <span class="mv-proposed-label">Your proposed time</span>
                <span class="mv-proposed-value">
                    {{ $meeting->formattedClientDate() }}@if($meeting->formattedClientTime()) at {{ $meeting->formattedClientTime() }}@endif
                </span>
            </div>
        @endif

        @if(!empty($showIcs) && !empty($icsUrl))
            <div class="mv-ics-wrap">
                <a href="{!! esc_url($icsUrl) !!}"
                   class="mv-btn mv-btn-ics">
                    Add to Calendar
                </a>
            </div>
        @endif

    </div>

@endsection
