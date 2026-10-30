<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/balance-payment-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Payment-aware rows for the balance summary (invoices only):
    amount paid, deposit applied, applied credits, refunded, and
    balance due.

    Split out of balance-summary so the invoice edit page can
    refresh just these rows after a payment, refund, or credit
    operation without re-rendering the interactive discount, tax,
    and promo controls above them. The wrapping element in
    balance-summary uses display:contents so these rows stay
    direct children of the totals grid.

    Rows that move money against the total carry is-deduction;
    the accounting-style parens are painted by CSS so scripted
    repaints and currency parsing see the bare value.

    The Refunded row shows every refund issued. data-reopening
    carries only the portion that restored what the client owes,
    which is what the balance math uses; write-offs are refunds
    that settled the obligation rather than reviving it. Machine
    value, so no grouping or symbol.

    Variables:
      $model             (Invoice)
      $appliedCredits    (CreditNote[])
      $amountRefunded    (float)     every refund, for display
      $reopeningRefunds  (float)     the balance-affecting portion
      $fmt               (callable)  currency formatter
      $isEdit            (callable)  true on the edit page
--}}

@if(($model->amount_paid ?? 0) > 0)
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Amount Paid</span>
        <span class="tssg-totals-value tssg-totals-paid is-deduction" id="tssg-amount-paid">
            {{ $fmt($model->amount_paid ?? 0) }}
        </span>
    </div>
@endif

@if(($model->deposit_applied ?? 0) > 0)
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Deposit</span>
        <span class="tssg-totals-value is-deduction" id="tssg-deposit-applied">
            {{ $fmt($model->deposit_applied ?? 0) }}
        </span>
    </div>
@endif

@if(!empty($appliedCredits))
    @foreach($appliedCredits as $credit)
        <div class="tssg-totals-row tssg-totals-row-credit">
            <span class="tssg-totals-label">
                Credit {{ $credit->reference_number }}
                @if($isEdit())
                    <button type="button"
                            class="tssg-unapply-credit-btn"
                            data-credit-id="{{ $credit->id }}"
                            data-invoice-id="{{ $model->id }}"
                            title="Remove this credit">
                        &times;
                    </button>
                @endif
            </span>
            <span class="tssg-totals-value tssg-totals-credit is-deduction" data-amount="{{ $credit->amount }}">
                {{ $fmt($credit->amount) }}
            </span>
        </div>
    @endforeach
@elseif(($model->credits_applied ?? 0) > 0)
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Credits Applied</span>
        <span class="tssg-totals-value is-deduction" id="tssg-credits-applied">
            {{ $fmt($model->credits_applied ?? 0) }}
        </span>
    </div>
@endif

@if($amountRefunded > 0)
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Refunded</span>
        <span class="tssg-totals-value tssg-totals-refunded"
              id="tssg-amount-refunded"
              data-reopening="{{ number_format((float) ($reopeningRefunds ?? 0), 2, '.', '') }}">
            {{ $fmt($amountRefunded) }}
        </span>
    </div>
@endif

<div class="tssg-totals-row tssg-totals-row-balance">
    <span class="tssg-totals-label">Balance Due</span>
    <span class="tssg-totals-value tssg-totals-balance" id="tssg-balance-due">
        {{ $fmt(max($model->balance_due ?? $model->total ?? 0, 0)) }}
    </span>
</div>
