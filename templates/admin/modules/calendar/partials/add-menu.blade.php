<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/add-menu.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What the '+' on a day opens: the things this viewer may add to
    that day, and nothing else. One menu per calendar root, drawn
    hidden. calendar.js fills it in for the day whose '+' was pressed
    (the day line, and the new service link's start date and way
    back) and hangs it under that '+' from 783px; on a phone the
    stylesheet docks it to the foot of the screen.

    Schedule visit and New meeting open their modals in place. New
    service is a real link, a signed one, since opening the page with
    no id makes a draft; its href is rewritten for each day. For
    someone who leads no service yet it says what comes after it,
    since Schedule visit only shows once there is a service to book.

    Variables:
      $add (array) CalendarController::addOptions()
--}}

<div class="tssg-calendar-add-menu"
     data-calendar-add-menu
     data-calendar-add-page="{!! esc_url($add['pageUrl']) !!}"
     role="menu"
     aria-label="Add to this day"
     hidden>

    {{-- Echoes the day the '+' named, for the eye; the '+' already said it aloud. --}}
    <p class="tssg-calendar-add-menu__day" data-calendar-add-day aria-hidden="true"></p>

    @if($add['visit'])
        <button type="button"
                class="tssg-calendar-add-menu__item"
                role="menuitem"
                data-calendar-add-option="visit">Schedule visit</button>
    @endif

    @if($add['meeting'])
        <button type="button"
                class="tssg-calendar-add-menu__item"
                role="menuitem"
                data-calendar-add-option="meeting">New meeting</button>
    @endif

    @if($add['serviceUrl'] !== '')
        <a href="{!! esc_url($add['serviceUrl']) !!}"
           class="tssg-calendar-add-menu__item"
           role="menuitem"
           data-calendar-add-option="service"
           data-calendar-add-base="{!! esc_url($add['serviceUrl']) !!}">
            New service
            @if($add['visitHint'])
                <span class="tssg-calendar-add-menu__hint">then schedule its visits</span>
            @endif
        </a>
    @endif

</div>
