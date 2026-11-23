<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-totals.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.section title="Totals" id="tssg-totals-section">
    <x-tssg.balance-summary
        :model="$model"
        mode="edit"
        :show-payments="true"
        promo-target-type="invoice"
        promo-context="admin"
        :amount-refunded="$amountRefunded ?? 0.0"
        :reopening-refunds="$reopeningRefunds ?? 0.0"
        :credit-on-account="$creditOnAccount ?? []"
        :applied-credits="$appliedCredits ?? []"
    />
</x-tssg.section>
