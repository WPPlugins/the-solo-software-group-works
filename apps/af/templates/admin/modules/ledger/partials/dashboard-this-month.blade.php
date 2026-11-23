<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/dashboard-this-month.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books dashboard's This month panel (AfApp::dashboardPanels(),
    modules/reports.md 10): the Profit and Loss for this month against
    last, on the basis the business reads its statements on, in the
    panel's own three words. One report widget, which runs the report
    through the one door and so stands down for anyone who may not
    open the profit and loss; they keep At a glance.
--}}

<x-tssg.report-widget report="af_profit_loss" range="this_month" compare="previous" title="This month"
    :labels="['Net Sales' => 'Money in', 'Costs' => 'Money out', 'Net Profit' => 'Net']" />
