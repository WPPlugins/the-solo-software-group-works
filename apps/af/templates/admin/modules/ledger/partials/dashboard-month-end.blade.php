<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/dashboard-month-end.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books dashboard's Month end panel (AfApp::dashboardPanels(),
    modules/month-end.md 4): one component that reads the month just
    ended and its checklist itself and stands down below the features
    tier, before the books' first month has ended and once the month
    is locked. Free, as the ledger is.
--}}

<x-tssg.month-end-panel />
