<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/deposit-control.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Deposit control for the proposal deposit section.

    A segmented toggle picks None / Flat / Percent. The body below it
    (amount, computed preview, due term) belongs to the two live
    modes and collapses under None, so the section reads as one
    decision instead of an amount field that doubles as an on switch.

    Every hint renders and the script shows the one belonging to the
    active mode. The display:none is jQuery initial state, same as
    the body below: the hidden attribute cannot be used here because
    .field-hint sets display:block, and an author rule beats the
    browser's [hidden] rule whatever its specificity.

    Percent is absent on documents without line items.

    The hidden deposit_is_percent input is the save target and the
    driver amount-field.js reads for the in-field symbol; the
    amount and due controls autosave on their own. deposit-control.js
    owns the mode, the flat/percent conversion, and the preview.

    Variables from DepositControl:
      $model $modeOptions() $modeHints() $mode() $isMode()
      $isPercent() $hasDeposit() $dueOptions() $defaultDue()
--}}

<div class="tssg-deposit-block"
     data-deposit-control
     data-mode="{{ $mode() }}"
     data-default-due="{{ $defaultDue() }}">

    <div class="field">
        <label class="field-label" id="tssg-deposit-mode-label">
            <strong>Deposit</strong>
        </label>

        <div class="tssg-segmented-toggle tssg-segmented-toggle--money tssg-segmented-toggle--full tssg-deposit-modes"
             role="radiogroup"
             aria-labelledby="tssg-deposit-mode-label">
            @foreach($modeOptions() as $value => $text)
                <button type="button"
                        class="tssg-segmented-toggle__option {{ $isMode($value) ? 'is-active' : '' }}"
                        role="radio"
                        aria-checked="{{ $isMode($value) ? 'true' : 'false' }}"
                        data-deposit-mode-opt="{{ $value }}">
                    {{ $text }}
                </button>
            @endforeach
        </div>

        @foreach($modeHints() as $hintMode => $hintText)
            <p class="field-hint tssg-deposit-hint"
               data-deposit-hint="{{ $hintMode }}"
               style="{{ $isMode($hintMode) ? '' : 'display:none' }}">{{ $hintText }}</p>
        @endforeach
    </div>

    <div class="tssg-deposit-body"
         data-deposit-body
         style="{{ $hasDeposit() ? '' : 'display:none' }}">

        <input type="hidden"
               id="deposit_is_percent"
               data-field="deposit_is_percent"
               class="autosave-field"
               value="{{ $isPercent() ? '1' : '0' }}">

        <x-tssg.amount-field
            :model="$model"
            name="deposit_amount"
            percent-field="deposit_is_percent"
            label="Deposit Amount" />

        <p class="tssg-deposit-computed" id="tssg-deposit-computed"></p>

        <x-tssg.select
            :model="$model"
            name="deposit_due"
            label="Deposit Due"
            :options="$dueOptions()" />
    </div>

</div>
