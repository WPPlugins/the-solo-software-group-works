<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/calendar-lanes.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One day's timed items on the hour grid, placed by the custom
    properties PacksTimeLanes worked out, and its "+N" chips. Shared
    by the Day view and each column of the Week view, so the markup
    calendar.js copies into a chip's list on first open lives here
    only: the rows a chip stands for carry is-chipped and its index
    (data-chip), and the chip's list ships empty.

    Expects:
      $items  (array) [{entry, style, chip}]
      $chips  (array) [{index, label, ariaLabel, style}]
--}}

<ul class="tssg-calendar-day__lanes">
    @foreach($items as $item)
        <li class="tssg-calendar-day__item{{ $item['chip'] !== null ? ' is-chipped' : '' }}" @if($item['chip'] !== null) data-chip="{{ $item['chip'] }}" @endif style="{{ $item['style'] }}">
            <x-tssg.calendar-entry-row :entry="$item['entry']" />
        </li>
    @endforeach

    @foreach($chips as $chip)
        <li class="tssg-calendar-day__item tssg-calendar-day__item--chip" style="{{ $chip['style'] }}">
            <details class="tssg-calendar-day__more" data-calendar-chip="{{ $chip['index'] }}">
                <summary class="tssg-calendar-day__more-label" aria-label="{{ $chip['ariaLabel'] }}">{{ $chip['label'] }}</summary>
                <ul class="tssg-calendar-day__more-list" data-calendar-chip-list></ul>
            </details>
        </li>
    @endforeach
</ul>
