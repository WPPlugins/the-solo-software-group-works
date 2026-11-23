<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/bill-totals.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The bill's totals (modules/expenses.md 4), the invoice totals'
    grid with Books' arithmetic: Subtotal, Tax (a figure typed, spread
    across the lines' cost at posting), Total, Paid, Credits and
    Balance. The content of #tssg-region-bill-totals, swapped by
    BillViewRefreshHandler; the line answers paint the figures too.

    Variables: $model (the bill), $totals
--}}

<div class="tssg-totals-grid tssg-bill-totals" id="tssg-bill-totals">
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Subtotal</span>
        <span class="tssg-totals-value" id="tssg-bill-subtotal">{{ $totals['subtotal'] }}</span>
    </div>
    <div class="tssg-totals-row tssg-totals-row-tax">
        <span class="tssg-totals-label">Tax</span>
        <div class="tssg-totals-input-wrap">
            <x-tssg.amount-field :model="$model" name="tax_amount" label="" fixed="currency" />
        </div>
    </div>
    <div class="tssg-totals-row tssg-totals-row-total">
        <span class="tssg-totals-label tssg-totals-total">Total</span>
        <span class="tssg-totals-value tssg-totals-total" id="tssg-bill-total">{{ $totals['total'] }}</span>
    </div>
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Paid</span>
        <span class="tssg-totals-value is-deduction" id="tssg-bill-paid">{{ $totals['paid'] }}</span>
    </div>
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Credits</span>
        <span class="tssg-totals-value is-deduction" id="tssg-bill-credits">{{ $totals['credits'] }}</span>
    </div>
    <div class="tssg-totals-row tssg-totals-row-balance">
        <span class="tssg-totals-label tssg-totals-total">Balance</span>
        <span class="tssg-totals-value tssg-totals-total" id="tssg-bill-balance">{{ $totals['balance'] }}</span>
    </div>
</div>

{{-- The balance a phone keeps in view (expenses.css). --}}
<div class="tssg-bill-balance-bar" aria-hidden="true">
    <span>Balance</span>
    <strong id="tssg-bill-balance-pinned">{{ $totals['balance'] }}</strong>
</div>
