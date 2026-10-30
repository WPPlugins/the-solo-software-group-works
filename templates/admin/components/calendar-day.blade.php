<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-day.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One day. On a desktop the timed rows sit on an hour grid, each
    placed by the custom properties CalendarDay worked out, under the
    Anytime strip; under 783px the same markup reads as the agenda, a
    list in time order with Anytime after it. Rows a "+N" chip stands
    for carry is-chipped and the chip's index (data-chip): hidden on
    the grid, listed on a phone. The chip is a native <details> whose
    list ships empty; calendar.js copies those rows into it on its
    first open, so a dense day sends each row once.
    Ongoing rows past the first three do the same on a desktop: hidden
    there (is-chipped) and listed again under "+N ongoing"; a phone
    lists every one and never shows the fold.

    A dense day also carries $folds, the agenda's hour groups: the
    phone shows them in place of the flat list (is-folded), the
    desktop keeps its grid. Anytime is a <details>, closed past
    eight items ($anytimeOpen).

    By servicer is a grouped list, so it is the agenda's to draw.

    The head's '+' opens the add menu for this day; addDate is '' on a
    past day or for a viewer who may add nothing.
--}}

<div class="tssg-calendar-dayview">

    @if($grouped)

        <x-tssg.calendar-agenda :date="$date" :days="1" group="servicer" />

    @else

        @if($canGroup)
            <div class="tssg-calendar-group" role="group" aria-label="Group the day">
                <button type="button"
                        class="tssg-calendar-group__option"
                        data-calendar-group-option="time"
                        aria-pressed="true">By time</button>
                <button type="button"
                        class="tssg-calendar-group__option"
                        data-calendar-group-option="servicer"
                        aria-pressed="false">By servicer</button>
            </div>
        @endif

        <header class="tssg-calendar-dayview__head">
            <h3 class="tssg-calendar-dayview__label">{{ $label }}</h3>
            @if($isToday)
                <span class="tssg-calendar-agenda__today">Today</span>
            @endif
            @if($countLabel !== '')
                <span class="tssg-calendar-dayview__count">{{ $countLabel }}</span>
            @endif
            @if($addDate !== '')
                <button type="button"
                        class="tssg-calendar-add"
                        data-calendar-add="{{ $addDate }}"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-label="Add on {{ $label }}"><span class="tssg-calendar-add__mark" aria-hidden="true"></span></button>
            @endif
        </header>

        @if($hiddenNote !== '')
            <p class="tssg-calendar-agenda__hidden">{{ $hiddenNote }}</p>
        @endif
        @if($visitsLocked)
            @includeIf('admin.modules.calendar.partials.visits-locked-note')
        @endif

        @if($isEmpty)
            <p class="tssg-calendar-empty">Nothing scheduled</p>
        @endif

        @if($ongoingRows !== [])
            <ul class="tssg-calendar-dayview__strip tssg-calendar-dayview__strip--ongoing">
                @foreach($ongoingRows as $row)
                    <li @if($row['folded']) class="is-chipped" @endif><x-tssg.calendar-entry-row :entry="$row['entry']" variant="ongoing" :day="$date" /></li>
                @endforeach
            </ul>
            @if($ongoingFolded !== [])
                <details class="tssg-calendar-dayview__ongoing-more">
                    <summary class="tssg-calendar-dayview__subhead">{{ $ongoingMoreLabel }}</summary>
                    <ul class="tssg-calendar-dayview__strip tssg-calendar-dayview__strip--ongoing">
                        @foreach($ongoingFolded as $entry)
                            <li><x-tssg.calendar-entry-row :entry="$entry" variant="ongoing" :day="$date" /></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endif

        @if($anytime !== [])
            <details class="tssg-calendar-dayview__anytime" @if($anytimeOpen) open @endif>
                <summary class="tssg-calendar-dayview__subhead">{{ $anytimeLabel }}</summary>
                <ul class="tssg-calendar-dayview__strip">
                    @foreach($anytime as $entry)
                        <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                    @endforeach
                </ul>
            </details>
        @endif

        <div class="tssg-calendar-day{{ $items === [] ? ' is-empty' : '' }}{{ $folds !== [] ? ' is-folded' : '' }}"
             data-calendar-grid
             data-calendar-grid-start="{{ $gridStart }}"
             data-calendar-grid-end="{{ $gridEnd }}"
             style="{{ $gridStyle }}">

            <ol class="tssg-calendar-day__rail" aria-hidden="true">
                @foreach($hours as $hour)
                    <li class="tssg-calendar-day__hour" style="{{ $hour['style'] }}">{{ $hour['label'] }}</li>
                @endforeach
            </ol>

            @include('admin.components.partials.calendar-lanes', ['items' => $items, 'chips' => $chips])

            @if($nowStyle !== '')
                <div class="tssg-calendar-day__now" data-calendar-now style="{{ $nowStyle }}">
                    <span class="screen-reader-text">Now</span>
                </div>
            @endif

        </div>

        @if($folds !== [])
            <div class="tssg-calendar-dayview__folds">
                @foreach($folds as $hour)
                    <details class="tssg-calendar-agenda__hour">
                        <summary class="tssg-calendar-agenda__hour-label">{{ $hour['label'] }}</summary>
                        <ul class="tssg-calendar-agenda__list">
                            @foreach($hour['entries'] as $entry)
                                <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        @endif

        @if($truncatedNote !== '')
            <p class="tssg-calendar-agenda__truncated">{{ $truncatedNote }}</p>
        @endif

    @endif

</div>
