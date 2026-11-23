<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/balance-summary.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Shared totals grid for invoices and proposals.

    Variables from BalanceSummary component:
      $model             (AbstractModel)
      $mode              ('edit' or 'view')
      $showPayments      (bool) - invoice payment rows
      $promoTargetType   'invoice' | 'proposal'
      $promoContext      'admin' | 'public'
      $promoPublicToken  string (public context only)
      $amountRefunded    (float) - total refunds for display
      $appliedCredits    (CreditNote[]) - individually applied credits

    Edit mode delegates the discount surface (promo / percent /
    flat) to <x-tssg.discount-control>. Tax is a single percent
    rate (blank = none); the row mirrors the discount manual row
    so the input and the resulting amount line up. Where named
    rates are on offer a select leads the row, each rate by name
    and then Other, which shows the percentage field; totals-core
    keeps the two in step. Both the currency override and tax row
    are gated by their global settings.

    data-currency carries the record's effective currency so
    totals-core formats every value in the correct symbol and
    re-formats live when the override changes.
--}}

<div class="tssg-totals-grid" data-currency="{{ $currencyCode() }}">

    {{-- Currency override --}}
    @if($isEdit() && $multiCurrencyEnabled())
        <div class="tssg-totals-currency">
            <x-tssg.select
                :model="$model"
                name="currency"
                label="Currency"
                :header="$currencyHeader()"
                :options="$currencyOptions()"
                :searchable="true" />
        </div>
    @endif

    {{-- Subtotal --}}
    <div class="tssg-totals-row">
        <span class="tssg-totals-label">Subtotal</span>
        <span class="tssg-totals-value" id="tssg-subtotal">
            {{ $fmt($model->subtotal ?? 0) }}
        </span>
    </div>

    {{-- Discount --}}
    @if($isEdit())
        <x-tssg.discount-control
            :model="$model"
            :target-type="$promoTargetType"
            :context="$promoContext"
            :public-token="$promoPublicToken" />
    @elseif($computedDiscount() > 0)
        <div class="tssg-totals-row">
            <span class="tssg-totals-label">Discount</span>
            <span class="tssg-totals-value is-deduction">{{ $fmt($computedDiscount()) }}</span>
        </div>
    @endif

    {{-- Tax (gated by the global tax setting). A single percent
         rate; blank means no tax. With named rates the select
         picks one and the percentage field shows for Other only. --}}
    @if($isEdit() && $taxEnabled())
        <div class="tssg-tax-block">
            <span class="tssg-totals-label">Tax</span>

            <div class="tssg-tax-row">
                <div class="tssg-tax-rate">
                    @if($hasNamedRates())
                        <select id="tssg-tax-rate-ref"
                                data-field="tax_rate_ref"
                                class="widefat autosave-field tssg-tax-rate-select"
                                aria-label="Tax rate">
                            @foreach($namedRates() as $rate)
                                <option value="{{ $rate['ref'] }}"
                                        data-percent="{{ $rate['percent'] }}"
                                        {{ $selectedRateRef() === $rate['ref'] ? 'selected' : '' }}>
                                    {{ $rate['label'] }}
                                </option>
                            @endforeach
                            <option value="" {{ $selectedRateRef() === '' ? 'selected' : '' }}>Other</option>
                        </select>
                    @endif

                    <div class="tssg-tax-rate-other" @if($selectedRateRef() !== '') hidden @endif>
                        <x-tssg.amount-field
                            :model="$model"
                            name="tax_rate"
                            fixed="percent"
                            label=""
                            placeholder="0.00" />
                    </div>
                </div>
                <span class="tssg-totals-value tssg-tax-value" id="tssg-tax-amount">
                    {{ $fmt($model->tax_amount ?? 0) }}
                </span>
            </div>
        </div>
    @elseif(!$isEdit() && ($model->tax_amount ?? 0) > 0)
        <div class="tssg-totals-row">
            <span class="tssg-totals-label">Tax</span>
            <span class="tssg-totals-value">{{ $fmt($model->tax_amount ?? 0) }}</span>
        </div>
    @endif

    {{-- Total --}}
    <div class="tssg-totals-row tssg-totals-row-total">
        <span class="tssg-totals-label">Total</span>
        <span class="tssg-totals-value tssg-totals-total" id="tssg-total">
            {{ $fmt($model->total ?? 0) }}
        </span>
    </div>

    {{-- Payment rows (invoices only). Wrapped for in-place refresh on the
         edit page; display:contents keeps them as direct grid children. --}}
    @if($showPayments)
        <div class="tssg-refresh-region" id="tssg-balance-payment-rows">
            @include('admin.components.balance-payment-rows', [
                'model'            => $model,
                'appliedCredits'   => $appliedCredits,
                'amountRefunded'   => $amountRefunded,
                'reopeningRefunds' => $reopeningRefunds,
                'creditOnAccount'  => $creditOnAccount,
                'fmt'              => $fmt,
                'isEdit'           => $isEdit,
            ])
        </div>
    @endif
</div>
