<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-month.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Six weeks of seven days. Each cell is a link to its day (the
    no-script path; calendar.js loads the day into the panel instead)
    with up to three dots and a plus past them; a day with only a
    project running keeps the empty dot row, so its count lines up.
    Span bars sit along the foot of each week,
    placed by the custom properties CalendarMonth computed; the week's
    --cal-bar-rows tells its cells how much room to leave for them.

    The bars are siblings of the cell links, never inside them, so a
    bar opens its item and a cell opens its day.
--}}

<div class="tssg-calendar-month">

    <div class="tssg-calendar-month__grid" role="group" aria-label="{{ $label }}">

        <div class="tssg-calendar-month__weekdays" aria-hidden="true">
            @foreach($weekdays as $weekday)
                <span class="tssg-calendar-month__weekday">{{ $weekday }}</span>
            @endforeach
        </div>

        @foreach($weeks as $week)
            <div class="tssg-calendar-month__week" style="{{ $week['style'] }}">

                @foreach($week['cells'] as $cell)
                    <a href="{!! esc_url($cell['url']) !!}"
                       class="{{ $cell['classes'] }}"
                       data-calendar-day="{{ $cell['date'] }}"
                       aria-label="{{ $cell['ariaLabel'] }}"
                       @if($cell['isToday']) aria-current="date" @endif>
                        <span class="tssg-calendar-month__number">{{ $cell['number'] }}</span>
                        @if($cell['countText'] !== '')
                            <span class="tssg-calendar-month__dots" aria-hidden="true">
                                @foreach($cell['marks'] as $mark)
                                    <span class="tssg-calendar-month__dot tssg-calendar-month__dot--{{ $mark }}"></span>
                                @endforeach
                            </span>
                            <span class="tssg-calendar-month__count" aria-hidden="true">{{ $cell['countText'] }}</span>
                        @endif
                    </a>
                @endforeach

                @if($week['bars'] !== [] || $week['more'] !== null)
                    <div class="tssg-calendar-month__bars">
                        @foreach($week['bars'] as $bar)
                            <button type="button"
                                    class="{{ $bar['classes'] }}"
                                    data-calendar-entry="{{ $bar['entryId'] }}"
                                    style="{{ $bar['style'] }}"
                                    aria-label="{{ $bar['ariaLabel'] }}">{{ $bar['title'] }}</button>
                        @endforeach

                        @if($week['more'] !== null)
                            <button type="button"
                                    class="tssg-calendar-bar tssg-calendar-bar--more"
                                    data-calendar-entry="{{ $week['more']['entryId'] }}"
                                    style="{{ $week['more']['style'] }}"
                                    aria-label="{{ $week['more']['ariaLabel'] }}">{{ $week['more']['label'] }}</button>
                        @endif
                    </div>
                @endif

            </div>
        @endforeach

    </div>

    @if($truncatedNote !== '')
        <p class="tssg-calendar-agenda__truncated tssg-calendar-month__truncated">{{ $truncatedNote }}</p>
    @endif

    <div class="tssg-calendar-month__panel" data-calendar-day-panel>
        <x-tssg.calendar-agenda :date="$date" :days="1" :group="$group" />
    </div>

</div>
