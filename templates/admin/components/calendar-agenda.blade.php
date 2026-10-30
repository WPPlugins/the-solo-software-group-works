<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-agenda.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Days in order, each a heading and its rows. CalendarAgenda hands
    over $blocks already sorted into day sections, a run of empty
    days being one section headed by its range; a busy day fills
    exactly one of timed, hours (the folded dense day) or servicers
    (By servicer), so each branch below is a plain loop. An empty
    section draws the shared empty row where a busy one draws cards.
    Anytime comes after the timed rows, under its own heading. By
    servicer, the day's own ongoing and anytime lists are empty and
    each person's group draws its own in the same order: ongoing
    spans, timed rows, then anytime.

    A day from today on carries the '+' that opens the add menu, when
    the viewer may add anything (addDate is '' otherwise), always at
    the end of its heading. A run of empty days ahead carries one, for
    the run's first day.

    In append mode only the sections and the Next button render, with
    no wrapper and no grouping pair: calendar.js puts them where the
    previous Next button stood.

    A Servicer on a lapsed license gets the visits-locked note above
    the days. A lock is a paid-build surface, so it comes through
    @includeIf and the free build, which strips the partial, prints
    nothing.
--}}

@if(!$append)
<div class="tssg-calendar-agenda">

    @if($canGroup)
        <div class="tssg-calendar-group" role="group" aria-label="Group the day">
            <button type="button"
                    class="tssg-calendar-group__option"
                    data-calendar-group-option="time"
                    aria-pressed="{{ $grouped ? 'false' : 'true' }}">By time</button>
            <button type="button"
                    class="tssg-calendar-group__option"
                    data-calendar-group-option="servicer"
                    aria-pressed="{{ $grouped ? 'true' : 'false' }}">By servicer</button>
        </div>
    @endif
@endif

    @if($hiddenNote !== '')
        <p class="tssg-calendar-agenda__hidden">{{ $hiddenNote }}</p>
    @endif
    @if($visitsLocked)
        @includeIf('admin.modules.calendar.partials.visits-locked-note')
    @endif

    @foreach($blocks as $block)

        <section class="tssg-calendar-agenda__day{{ $block['isToday'] ? ' is-today' : '' }}{{ $block['isEmpty'] ? ' is-empty' : '' }}"
                 data-calendar-agenda-day="{{ $block['date'] }}">

            <header class="tssg-calendar-agenda__head">
                <h3 class="tssg-calendar-agenda__label">{{ $block['label'] }}</h3>
                @if($block['isToday'])
                    <span class="tssg-calendar-agenda__today">Today</span>
                @endif
                @if($block['countLabel'] !== '')
                    <span class="tssg-calendar-agenda__count">{{ $block['countLabel'] }}</span>
                @endif
                @if($block['addDate'] !== '')
                    <button type="button"
                            class="tssg-calendar-add"
                            data-calendar-add="{{ $block['addDate'] }}"
                            aria-haspopup="menu"
                            aria-expanded="false"
                            aria-label="Add on {{ $block['addLabel'] }}"><span class="tssg-calendar-add__mark" aria-hidden="true"></span></button>
                @endif
            </header>

            @if($block['isEmpty'])
                <p class="tssg-calendar-empty">Nothing scheduled</p>
            @endif

            @if($block['ongoing'] !== [])
                <ul class="tssg-calendar-agenda__list tssg-calendar-agenda__list--ongoing">
                    @foreach($block['ongoing'] as $entry)
                        <li><x-tssg.calendar-entry-row :entry="$entry" variant="ongoing" :day="$block['date']" /></li>
                    @endforeach
                </ul>
            @endif

            @if($block['timed'] !== [])
                <ul class="tssg-calendar-agenda__list">
                    @foreach($block['timed'] as $entry)
                        <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                    @endforeach
                </ul>
            @endif

            @foreach($block['hours'] as $hour)
                <details class="tssg-calendar-agenda__hour">
                    <summary class="tssg-calendar-agenda__hour-label">{{ $hour['label'] }}</summary>
                    <ul class="tssg-calendar-agenda__list">
                        @foreach($hour['entries'] as $entry)
                            <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                        @endforeach
                    </ul>
                </details>
            @endforeach

            @if($block['anytime'] !== [])
                <p class="tssg-calendar-agenda__subhead">{{ $block['anytimeLabel'] }}</p>
                <ul class="tssg-calendar-agenda__list">
                    @foreach($block['anytime'] as $entry)
                        <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                    @endforeach
                </ul>
            @endif

            @foreach($block['servicers'] as $servicer)
                <div class="tssg-calendar-agenda__servicer">
                    <h4 class="tssg-calendar-agenda__servicer-name">
                        {{ $servicer['name'] }}
                        <span class="tssg-calendar-agenda__servicer-count">{{ $servicer['countLabel'] }}</span>
                    </h4>
                    @if($servicer['ongoing'] !== [])
                        <ul class="tssg-calendar-agenda__list tssg-calendar-agenda__list--ongoing">
                            @foreach($servicer['ongoing'] as $entry)
                                <li><x-tssg.calendar-entry-row :entry="$entry" variant="ongoing" :day="$block['date']" /></li>
                            @endforeach
                        </ul>
                    @endif
                    @if($servicer['timed'] !== [])
                        <ul class="tssg-calendar-agenda__list">
                            @foreach($servicer['timed'] as $entry)
                                <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                            @endforeach
                        </ul>
                    @endif
                    @if($servicer['anytime'] !== [])
                        @if($servicer['anytimeLabel'] !== '')
                            <p class="tssg-calendar-agenda__subhead">{{ $servicer['anytimeLabel'] }}</p>
                        @endif
                        <ul class="tssg-calendar-agenda__list">
                            @foreach($servicer['anytime'] as $entry)
                                <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach

        </section>

    @endforeach

    @if($truncatedNote !== '')
        <p class="tssg-calendar-agenda__truncated">{{ $truncatedNote }}</p>
    @endif

    @if($nextDate !== '')
        <button type="button"
                class="tssg-calendar-agenda__more"
                data-calendar-more
                data-calendar-date="{{ $nextDate }}">{{ $nextLabel }}</button>
    @endif

@if(!$append)
</div>
@endif
