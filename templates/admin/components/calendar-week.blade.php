<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-week.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One week. Every value arrives ready from CalendarWeek.

    The phone block and the desktop board are both drawn; the
    stylesheet shows one per width. On a phone: the week strip, its
    pills linking to each day of this week, and the picked day's
    agenda under it in the day panel, which calendar.js swaps on a
    pill tap through the range route's 'day' part. On a desktop: the
    headings (each a link to its Day view, with the '+' from today
    on), the multi-day bars across the top, the untimed rows, and the
    hour grid, one [data-calendar-grid] per column so the chips and
    the now line work as they do on Day.

    By servicer is a grouped list, so it is the agenda's to draw,
    over the week's seven days.
--}}

<div class="tssg-calendar-weekview">

    @if($grouped)

        <x-tssg.calendar-agenda :date="$weekStart" :days="7" group="servicer" />

    @else

        @if($canGroup)
            <div class="tssg-calendar-group" role="group" aria-label="Group the week">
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

        @if($hiddenNote !== '')
            <p class="tssg-calendar-agenda__hidden">{{ $hiddenNote }}</p>
        @endif
        @if($visitsLocked)
            @includeIf('admin.modules.calendar.partials.visits-locked-note')
        @endif

        <div class="tssg-calendar-weekview__phone">
            <x-tssg.calendar-week-strip :days="$stripDays" :links="true" label="Pick a day" />

            <div class="tssg-calendar-weekview__panel" data-calendar-day-panel>
                <x-tssg.calendar-agenda :date="$date" :days="1" :groupable="false" />
            </div>
        </div>

        <div class="tssg-calendar-weekview__board" role="group" aria-label="{{ $label }}">

            <div class="tssg-calendar-weekview__heads">
                <span class="tssg-calendar-weekview__corner" aria-hidden="true"></span>
                @foreach($columns as $column)
                    <div class="tssg-calendar-weekview__head{{ $column['isToday'] ? ' is-today' : '' }}">
                        <a href="{!! esc_url($column['dayUrl']) !!}"
                           class="tssg-calendar-weekview__date"
                           aria-label="{{ $column['dayLabel'] }}"
                           @if($column['isToday']) aria-current="date" @endif>
                            <span class="tssg-calendar-weekview__weekday">{{ $column['weekday'] }}</span>
                            <span class="tssg-calendar-weekview__number">{{ $column['number'] }}</span>
                        </a>
                        @if($column['addDate'] !== '')
                            <button type="button"
                                    class="tssg-calendar-add"
                                    data-calendar-add="{{ $column['addDate'] }}"
                                    aria-haspopup="menu"
                                    aria-expanded="false"
                                    aria-label="Add on {{ $column['addLabel'] }}"><span class="tssg-calendar-add__mark" aria-hidden="true"></span></button>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($bars !== [] || $more !== null)
                <div class="tssg-calendar-weekview__spans" style="{{ $barStyle }}">
                    @foreach($bars as $bar)
                        <button type="button"
                                class="{{ $bar['classes'] }}"
                                data-calendar-entry="{{ $bar['entryId'] }}"
                                style="{{ $bar['style'] }}"
                                aria-label="{{ $bar['ariaLabel'] }}">{{ $bar['title'] }}</button>
                    @endforeach

                    @if($more !== null)
                        <button type="button"
                                class="tssg-calendar-bar tssg-calendar-bar--more"
                                data-calendar-entry="{{ $more['entryId'] }}"
                                style="{{ $more['style'] }}"
                                aria-label="{{ $more['ariaLabel'] }}">{{ $more['label'] }}</button>
                    @endif
                </div>
            @endif

            @if($hasAnytime)
                <div class="tssg-calendar-weekview__anytime">
                    <span class="tssg-calendar-weekview__anytime-label">Anytime</span>
                    @foreach($columns as $column)
                        <div class="tssg-calendar-weekview__cell">
                            @if($column['anytime'] !== [])
                                <ul class="tssg-calendar-weekview__list">
                                    @foreach($column['anytime'] as $entry)
                                        <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if($column['anytimeMore'] !== [])
                                <details class="tssg-calendar-weekview__more">
                                    <summary class="tssg-calendar-weekview__more-label">{{ $column['moreLabel'] }}</summary>
                                    <ul class="tssg-calendar-weekview__list">
                                        @foreach($column['anytimeMore'] as $entry)
                                            <li><x-tssg.calendar-entry-row :entry="$entry" /></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="tssg-calendar-weekview__grid" style="{{ $gridStyle }}">
                <ol class="tssg-calendar-day__rail" aria-hidden="true">
                    @foreach($hours as $hour)
                        <li class="tssg-calendar-day__hour" style="{{ $hour['style'] }}">{{ $hour['label'] }}</li>
                    @endforeach
                </ol>

                @foreach($columns as $column)
                    <div class="tssg-calendar-weekview__col{{ $column['isToday'] ? ' is-today' : '' }}"
                         data-calendar-grid
                         data-calendar-grid-start="{{ $gridStart }}"
                         data-calendar-grid-end="{{ $gridEnd }}">
                        @include('admin.components.partials.calendar-lanes', ['items' => $column['items'], 'chips' => $column['chips']])

                        @if($column['nowStyle'] !== '')
                            <div class="tssg-calendar-day__now" data-calendar-now style="{{ $column['nowStyle'] }}">
                                <span class="screen-reader-text">Now</span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

        </div>

        @if($truncatedNote !== '')
            <p class="tssg-calendar-agenda__truncated">{{ $truncatedNote }}</p>
        @endif

    @endif

</div>
