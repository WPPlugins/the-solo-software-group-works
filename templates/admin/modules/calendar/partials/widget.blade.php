<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/widget.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The dashboard widget's body for one day, for CalendarHandler's
    range route (view=widget). calendar.js puts it inside the
    widget's region; the root and the detail sheet stay as they are.

      $date  Y-m-d
--}}

<x-tssg.calendar-dashboard-widget :date="$date" :body-only="true" />
