<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/dashboard-unpaid-invoices.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books dashboard's Unpaid invoices panel
    (AfApp::dashboardPanels(), modules/reports.md 10): the Accounts
    Receivable Aging as of today, its total and the five buckets as a
    strip of bars, each bar opening the invoice list for that bucket.
    One report widget, which stands down below the report's tier.
--}}

<x-tssg.report-widget report="af_ar_aging" title="Unpaid invoices" :chart="true" />
