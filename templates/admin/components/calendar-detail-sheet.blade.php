<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-detail-sheet.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The calendar's detail sheet, empty: the sheet every page draws,
    under the calendar's own class (its kind colors, and where its
    panel stops what it scrolls into view) and its own hook for
    calendar.js, which puts the detail route's html into the body.
    The dialog is named by the item's title, which arrives with it.
--}}

<x-tssg.sheet id="tssg-calendar-detail-sheet"
              class="tssg-calendar-sheet"
              labelledby="tssg-calendar-sheet-title"
              data-calendar-sheet />
