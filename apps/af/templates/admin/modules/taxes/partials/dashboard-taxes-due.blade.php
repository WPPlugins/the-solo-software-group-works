<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/dashboard-taxes-due.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books dashboard's Taxes due panel (AfApp::dashboardPanels(),
    modules/taxes.md 10): one component that reads the periods past
    due or due this month itself and stands down below the features
    tier and while no agency exists.
--}}

<x-tssg.taxes-due-panel />
