<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-dashboard-widget.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The calendar widget, a dashboard panel: first in the CRM's order,
    last in Books', wherever the person has moved it. Every value
    arrives ready from CalendarDashboardWidget; the view lays it out.

    The root and the detail sheet render once, with the page. What
    sits between them is the body, which calendar.js replaces with
    the range route's html (view=widget) when the viewer steps a day
    or picks one from the strip. That route renders this same view
    with $bodyOnly, so the body is written once, here, and the root
    and sheet are skipped around it.

    Rows are CalendarEntryRow buttons, which open the detail sheet;
    the more links and the footer lines go to the Calendar page.

    The '+' beside the steps is part of the body, so it follows the
    day. What it opens renders with the root, as on the Calendar page:
    the add menu, the visit modals (paid, reached with @includeIf)
    and the meeting modal and its cancel confirm, so a booking made
    here saves without leaving the dashboard.
--}}

@unless($bodyOnly)
<section class="tssg-calendar tssg-calendar--widget tssg-calendar-widget"
         data-calendar-root
         data-calendar-view="widget"
         data-calendar-date="{{ $date }}"
         aria-label="Your schedule">

    <div class="tssg-calendar-widget__body" data-calendar-region aria-live="polite">
@endunless

        <header class="tssg-calendar-widget__head">
            <h2 class="tssg-calendar-widget__label" data-calendar-label>{{ $label }}</h2>

            <div class="tssg-calendar-widget__steps">
                <button type="button"
                        class="tssg-calendar-widget__step"
                        data-calendar-step="prev"
                        data-calendar-date="{{ $prevDate }}"
                        aria-label="Previous day"><span aria-hidden="true">&lsaquo;</span></button>
                <button type="button"
                        class="tssg-calendar-widget__step"
                        data-calendar-step="next"
                        data-calendar-date="{{ $nextDate }}"
                        aria-label="Next day"><span aria-hidden="true">&rsaquo;</span></button>
            </div>

            @if($addDate !== '')
                <button type="button"
                        class="tssg-calendar-add"
                        data-calendar-add="{{ $addDate }}"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-label="Add on {{ $addLabel }}"><span class="tssg-calendar-add__mark" aria-hidden="true"></span></button>
            @endif

            <div class="tssg-calendar-widget__tools">
                <x-tssg.calendar-scope-pill context="widget" />

                <a href="{!! esc_url($dayUrl) !!}" class="tssg-calendar-widget__open">
                    <x-tssg.icon name="calendar" />
                    <span>Open calendar</span>
                </a>
            </div>
        </header>

        <x-tssg.calendar-week-strip :days="$weekDays" />

        <div class="tssg-calendar-widget__day">

            @if($ongoing !== [])
                <ul class="tssg-calendar-widget__list tssg-calendar-widget__list--ongoing" aria-label="Ongoing">
                    @foreach($ongoing as $entry)
                        <li><x-tssg.calendar-entry-row :entry="$entry" variant="ongoing" :day="$date" /></li>
                    @endforeach
                </ul>
                @if($ongoingMore !== '')
                    <a href="{!! esc_url($dayUrl) !!}" class="tssg-calendar-widget__more">{{ $ongoingMore }}</a>
                @endif
            @endif

            @if($timed !== [])
                <ul class="tssg-calendar-widget__list" aria-label="Scheduled">
                    @foreach($timed as $entry)
                        <li><x-tssg.calendar-entry-row :entry="$entry" variant="compact" :day="$date" /></li>
                    @endforeach
                </ul>
            @endif

            @if($anytime !== [])
                <details class="tssg-calendar-widget__anytime" @if($anytimeOpen) open @endif>
                    <summary class="tssg-calendar-widget__anytime-toggle">{{ $anytimeLabel }}</summary>
                    <ul class="tssg-calendar-widget__list">
                        @foreach($anytime as $entry)
                            <li><x-tssg.calendar-entry-row :entry="$entry" variant="compact" :day="$date" /></li>
                        @endforeach
                    </ul>
                </details>
            @endif

            @if($timedMore !== '')
                <a href="{!! esc_url($dayUrl) !!}" class="tssg-calendar-widget__more">{{ $timedMore }}</a>
            @endif

            @if($isEmpty)
                <div class="tssg-calendar-widget__empty">
                    <p class="tssg-calendar-empty">{{ $emptyText }}</p>
                    @if($hiddenText !== '')
                        <p class="tssg-calendar-widget__hidden">{{ $hiddenText }}</p>
                    @endif
                    @if($visitsLocked)
                        @includeIf('admin.modules.calendar.partials.visits-locked-note')
                    @endif
                    @if($nextText !== '')
                        <p class="tssg-calendar-widget__next">
                            Next: <a href="{!! esc_url($nextUrl) !!}">{{ $nextText }}</a>
                        </p>
                    @endif
                </div>
            @endif

        </div>

        @if($hasFooter)
            <footer class="tssg-calendar-widget__foot">
                @if($needsLogText !== '')
                    <a href="{!! esc_url($needsLogUrl) !!}" class="tssg-calendar-widget__needs-log">{{ $needsLogText }}</a>
                @endif
                @if($teamText !== '')
                    <p class="tssg-calendar-widget__team">{{ $teamText }}</p>
                @endif
                @if($unassignedText !== '')
                    <button type="button"
                            class="tssg-calendar-widget__unassigned"
                            data-calendar-scope-pick="unassigned">{{ $unassignedText }}</button>
                @endif
            </footer>
        @endif

@unless($bodyOnly)
    </div>

    <x-tssg.calendar-detail-sheet />

    @if($add['any'])
        @include('admin.modules.calendar.partials.add-menu', ['add' => $add])
    @endif

    @includeIf('admin.modules.calendar.partials.visit-modals')

    @if($add['meeting'])
        @include('admin.partials.meeting-modal')
        @include('admin.partials.meeting-cancel-modal')
    @endif

</section>
@endunless
