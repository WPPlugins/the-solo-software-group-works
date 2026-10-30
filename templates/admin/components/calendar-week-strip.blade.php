<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-week-strip.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Seven day pills, each loading its day under the strip (calendar.js,
    off data-calendar-day). In the widget a pill is a button and the
    selected one is pressed; in the Week view ($links) it is a link to
    that day, the picked one aria-current. Today carries aria-current
    in both. The dots are drawing only: the count is in the pill's
    label.
--}}

<nav class="tssg-calendar-week" aria-label="{{ $label }}">
    @foreach($days as $day)
        @if($links)
            <a href="{!! esc_url($day['url']) !!}"
               class="tssg-calendar-week__day{{ $modifiers($day) }}"
               data-calendar-day="{{ $day['date'] }}"
               @if($current($day) !== '') aria-current="{{ $current($day) }}" @endif
               aria-label="{{ $day['label'] }}">
                <span class="tssg-calendar-week__weekday" aria-hidden="true">{{ $day['weekday'] }}</span>
                <span class="tssg-calendar-week__number" aria-hidden="true">{{ $day['dayNumber'] }}</span>
                <span class="tssg-calendar-week__dots" aria-hidden="true">
                    @foreach($dots((int) $day['count']) as $mark)
                        <span class="tssg-calendar-week__dot tssg-calendar-week__dot--{{ $mark }}"></span>
                    @endforeach
                </span>
            </a>
        @else
            <button type="button"
                    class="tssg-calendar-week__day{{ $modifiers($day) }}"
                    data-calendar-day="{{ $day['date'] }}"
                    aria-pressed="{{ $pressed($day) }}"
                    @if($day['isToday']) aria-current="date" @endif
                    aria-label="{{ $day['label'] }}">
                <span class="tssg-calendar-week__weekday" aria-hidden="true">{{ $day['weekday'] }}</span>
                <span class="tssg-calendar-week__number" aria-hidden="true">{{ $day['dayNumber'] }}</span>
                <span class="tssg-calendar-week__dots" aria-hidden="true">
                    @foreach($dots((int) $day['count']) as $mark)
                        <span class="tssg-calendar-week__dot tssg-calendar-week__dot--{{ $mark }}"></span>
                    @endforeach
                </span>
            </button>
        @endif
    @endforeach
</nav>
