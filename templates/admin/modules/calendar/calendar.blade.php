<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/calendar.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Calendar page.

    Everything below the nav is the region, which calendar.js swaps
    for the range route's html as the viewer steps, changes view or
    groups; the first paint is the same partial, drawn here. The nav
    and the region share one panel, the card every other screen sits
    in; the time-zone line stays under it, on the page. The root
    carries what that route needs back: the view, the day, the
    grouping and the page URL the steps fall back to.

    The '+' on a day opens the add menu, drawn here once when the
    viewer may add anything. Its modals sit after the root: the visit
    pair through the strip-listed visit-modals partial (paid, so it is
    reached with @includeIf), and the meeting modal and its cancel
    confirm directly, since elsewhere they arrive only with the
    schedule-meeting button.

    Variables from CalendarController::render():
      $pageTitle     (string) 'Calendar'
      $view          (string) 'agenda' | 'day' | 'week' | 'month', from prefs
      $date          (string) Y-m-d, from &date= or today
      $group         (string) 'time'
      $pageUrl       (string) the page, no date
      $today         (string) Y-m-d
      $timezoneLabel (string) the site time zone, in words
      $add           (array)  CalendarController::addOptions()
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="calendar"
        title="Calendar"
    />
@endsection

@section('content')

    <hr class="wp-header-end">

    <div class="tssg-calendar tssg-calendar--page"
         data-calendar-root
         data-calendar-view="{{ $view }}"
         data-calendar-date="{{ $date }}"
         data-calendar-group="{{ $group }}"
         data-calendar-url="{!! esc_url($pageUrl) !!}">

        <div class="tssg-calendar__panel">
            <x-tssg.calendar-nav :view="$view" :date="$date" />

            <div class="tssg-calendar__region" data-calendar-region aria-live="polite">
                @include('admin.modules.calendar.partials.region', [
                    'view'  => $view,
                    'date'  => $date,
                    'part'  => '',
                    'group' => $group,
                ])
            </div>
        </div>

        <p class="tssg-calendar__footer">{{ $timezoneLabel }}</p>

        @if($add['any'])
            @include('admin.modules.calendar.partials.add-menu', ['add' => $add])
        @endif

        <x-tssg.calendar-detail-sheet />

    </div>

    @includeIf('admin.modules.calendar.partials.visit-modals')

    @if($add['meeting'])
        @include('admin.partials.meeting-modal')
        @include('admin.partials.meeting-cancel-modal')
    @endif

@endsection
