<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-open-bills.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Open bills panel (modules/vendors.md 4): the five nearest their
    due date, each linking to its bill, a due date past today in the
    overdue tone; View all opens the Bills tab filtered to the vendor.

    Variables: $openBills (the formatted rows), $openBillCount, $billsUrl
--}}

<x-tssg.sidebar-panel title="Open bills" id="tssg-vendor-open-bills" description="What is still to pay, the nearest due first.">
    @forelse($openBills as $bill)
        <div class="tssg-vendor-line {{ $bill['overdue'] ? 'is-overdue' : '' }}">
            <a class="tssg-vendor-line-ref tssg-activity-link" href="{!! esc_url($bill['url']) !!}">{{ $bill['reference'] }}</a>
            <span class="tssg-vendor-line-date">{{ $bill['due'] }}</span>
            <span class="tssg-vendor-line-amount">{{ $bill['balance'] }}</span>
        </div>
    @empty
        <p class="tssg-sidebar-empty-state">No open bills.</p>
    @endforelse
    @if($openBillCount > count($openBills))
        <p class="tssg-vendor-panel-foot">
            <a class="tssg-link" href="{!! esc_url($billsUrl) !!}">View all {{ $openBillCount }}</a>
        </p>
    @endif
</x-tssg.sidebar-panel>
