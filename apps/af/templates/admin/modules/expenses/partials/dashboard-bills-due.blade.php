<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/dashboard-bills-due.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books dashboard's Bills due panel (AfApp::dashboardPanels(),
    modules/expenses.md 10): one component that reads the next
    fourteen days' open bills itself and stands down below the core
    tier. Free on both editions; the paid Receipts to review card
    joins it in round C through its own partial.
--}}

<x-tssg.bills-due-panel />
