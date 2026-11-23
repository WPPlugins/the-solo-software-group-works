<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/dashboard-calendar.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Core's calendar widget as a dashboard panel
    (DashboardController::calendar()), in every app's registry: first
    where the app does not place it, where the app's own order puts
    it otherwise. The widget reads its own data.
--}}

<x-tssg.calendar-dashboard-widget />
