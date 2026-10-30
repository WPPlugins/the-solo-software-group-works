<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-entry-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One calendar item. A button rather than a link: it opens the
    detail sheet, and the sheet carries the link to the record when
    the viewer may open it. Every string arrives ready from
    CalendarEntryRow; the view only lays the parts out per variant.
    Who is on it sits outside the line that is cut short, so a narrow
    screen loses the title's tail before the initials or the name. A
    double booking's tag sits beside the badge, in every variant; the
    aria-label already says it, so a screen reader hears it once.
--}}

<button type="button"
        class="{{ $classes }}"
        data-calendar-entry="{{ $entryId }}"
        aria-label="{{ $ariaLabel }}">

    @if($variant === 'compact')

        <span class="tssg-calendar-row__time">{{ $timeText }}</span>
        <span class="tssg-calendar-row__line">{{ $compactLine() }}</span>
        @if($assignee !== '')
            <span class="tssg-calendar-row__initials">{{ $assignee }}</span>
        @endif

    @elseif($variant === 'ongoing')

        <span class="tssg-calendar-row__line">
            <span class="tssg-calendar-row__title">{{ $title }}</span>
            @if($spanText !== '')
                {{-- One line, so no stray space joins the two forms. --}}
                <span class="tssg-calendar-row__span"><span class="tssg-calendar-row__span-full">{{ $spanText }}</span><span class="tssg-calendar-row__span-short">{{ $spanShort }}</span></span>
            @endif
            @if($assignee !== '')
                <span class="tssg-calendar-row__who">{{ $assignee }}</span>
            @endif
        </span>

    @else

        <span class="tssg-calendar-row__time">
            <span class="tssg-calendar-row__start">{{ $timeText }}</span>
            @if($timeEnd !== '')
                <span class="tssg-calendar-row__end">{{ $timeEnd }}</span>
            @endif
        </span>

        <span class="tssg-calendar-row__body">
            <span class="tssg-calendar-row__title">{{ $title }}</span>
            @if($meta !== '')
                <span class="tssg-calendar-row__meta">{{ $meta }}</span>
            @endif
        </span>

    @endif

    @if($overlaps)
        <span class="tssg-calendar-row__flag">Overlaps</span>
    @endif
    @if($badge !== '')
        <span class="tssg-calendar-row__badge tssg-calendar-row__badge--{{ $badgeTone }}">{{ $badge }}</span>
    @endif

</button>
