<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/dashboard-my-trips.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The My trips panel on a Servicer's dashboard
    (AfApp::dashboardPanels(), modules/expenses.md 10): one component
    that reads the person's own trips and stands down at the core
    tier, where the Mileage tab lists every trip. Free on both
    editions.
--}}

<x-tssg.my-trips-panel />
