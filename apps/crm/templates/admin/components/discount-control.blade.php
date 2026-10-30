<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/discount-control.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Unified discount control inside the edit-mode totals grid.

    Collapsed behind an "Add a discount" link (the field-toggle
    pattern, matching the client's "Add Fax"); expands when the
    link is clicked or when the record already has a discount.
    The clear X (right of the mode toggle) wipes the discount and
    collapses the block back to the link.

    One green segmented toggle picks the source. Percent/flat use
    <x-tssg.amount-field> (in-field $ / % symbol + clear button,
    identical to the deposit). The promo widget lives in the
    promo body. Deposit invoices drop the promo source entirely
    (modeOptions and the body both gate on allowPromo).
    discount-control.js owns the behavior.

    Variables from DiscountControl:
      $model $targetType $context $publicToken
      $modeOptions() $mode() $isMode() $isPercent()
      $hasDiscount() $computedFormatted() $allowPromo()
--}}

<div class="tssg-discount-toggle-wrap field-toggle-wrap {{ $hasDiscount() ? 'is-open' : '' }}">

    <a href="#" class="field-toggle-link tssg-add-discount-link">
        <x-tssg.icon name="plus" />Add a discount
    </a>

    <div class="field-toggle-field">
        <div class="tssg-discount-block"
             data-discount-control
             data-mode="{{ $mode() }}"
             data-target-type="{{ $targetType }}">

            <div class="tssg-discount-head">
                <div class="tssg-discount-head-top">
                    <span class="tssg-totals-label">Discount</span>

                    <button type="button"
                            class="tssg-discount-clear"
                            data-discount-clear
                            title="Clear discount">
                        <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
                    </button>
                </div>

                <div class="tssg-segmented-toggle tssg-segmented-toggle--money tssg-discount-modes"
                     role="radiogroup"
                     aria-label="Discount type">
                    @foreach($modeOptions() as $value => $text)
                        <button type="button"
                                class="tssg-segmented-toggle__option {{ $isMode($value) ? 'is-active' : '' }}"
                                role="radio"
                                aria-checked="{{ $isMode($value) ? 'true' : 'false' }}"
                                data-discount-mode-opt="{{ $value }}">
                            {{ $text }}
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Drives the amount-field symbol, the autosave, and
                 the totals recompute. --}}
            <input type="hidden"
                   id="discount_is_percent"
                   data-field="discount_is_percent"
                   class="autosave-field"
                   value="{{ $isPercent() ? '1' : '0' }}">

            {{-- Promo source --}}
            @if($allowPromo())
                @includeIf('admin.partials.discount-promo-body')
            @endif

            {{-- Manual source: amount-field on the left, resulting
                 discount on the right under the subtotal value. --}}
            <div class="tssg-discount-manual"
                 data-discount-body="manual"
                 style="{{ $isMode('promo') ? 'display:none' : '' }}">

                <x-tssg.amount-field
                    :model="$model"
                    name="discount_amount"
                    percent-field="discount_is_percent"
                    label="" />

                <span class="tssg-totals-value tssg-discount-value is-deduction"
                      id="tssg-discount-computed">{{ $computedFormatted() }}</span>
            </div>
        </div>
    </div>
</div>
