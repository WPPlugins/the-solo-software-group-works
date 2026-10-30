<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/region.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What sits under the calendar nav: drawn by the page on first
    paint and by CalendarHandler's range route on every step after.
    A pure switch; each component resolves its own rows.

      $view   'agenda' | 'day' | 'week' | 'month'
      $date   Y-m-d
      $part   ''     the whole view
              'more' the agenda's next fourteen days, appended
              'day'  one day's agenda, for the month's panel or the
                     week's phone panel (which has no grouping pair:
                     the week's own sits above its strip)
      $group  'time' | 'servicer'
--}}

@if($part === 'more')
    <x-tssg.calendar-agenda :date="$date" :days="14" :group="$group" :append="true" />
@elseif($part === 'day')
    <x-tssg.calendar-agenda :date="$date" :days="1" :group="$group" :groupable="$view !== 'week'" />
@elseif($view === 'day')
    <x-tssg.calendar-day :date="$date" :group="$group" />
@elseif($view === 'week')
    <x-tssg.calendar-week :date="$date" :group="$group" />
@elseif($view === 'month')
    <x-tssg.calendar-month :date="$date" :group="$group" />
@else
    <x-tssg.calendar-agenda :date="$date" :days="14" :group="$group" />
@endif
