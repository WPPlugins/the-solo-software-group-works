<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/vendor-balance-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Balance panel on the vendor page (VendorBalancePanel): the
    figures as the vendor owes them, and the two refresh attributes
    core's activity-refresh.js reads to redraw it after a payment.
--}}

<x-tssg.sidebar-panel title="Balance"
                      id="tssg-vendor-balance-panel"
                      :data-attrs="['panel-refresh' => 'tssg_af_vendor_balance_panel', 'model-id' => $vendorId]"
                      description="Open bills, less the payments and credits no bill has taken.">
    <div class="tssg-info-grid">
        <x-tssg.info-item label="Open bills" :value="$open" />
        @if($hasFronted)
            <x-tssg.info-item label="Expenses fronted" :value="$fronted" />
        @endif
        <x-tssg.info-item label="Unapplied payments" :value="$unapplied" />
        <x-tssg.info-item label="Available credits" :value="$credits" />
        @if($hasSurplus)
            <x-tssg.info-item label="Unapplied" :value="$surplus" :full-width="true" />
        @else
            <x-tssg.info-item label="Balance" :value="$owed" :full-width="true" />
        @endif
    </div>
    @if($settled)
        <p class="tssg-sidebar-empty-state">Nothing is owed.</p>
    @endif
</x-tssg.sidebar-panel>
