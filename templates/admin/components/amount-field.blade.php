<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/amount-field.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Amount input with an in-field $ / % symbol. The symbol is
     swapped by amount-field.js when the toggle named in
     data-percent-field changes. In fixed mode no toggle is wired,
     so data-percent-field is omitted and the symbol stays put.
     Custom markup (not <x-tssg.field>) so the symbols sit inside
     .field-input-wrap alongside the auto-injected clear button;
     input-clear.js leaves the wrap alone. Pass an empty label to
     render the input on its own (e.g. inside the totals grid). --}}

<div class="field text-field tssg-amount-field"
     data-type="{{ $dataType() }}"
     @if(!$isFixed()) data-percent-field="{{ $percentField }}" @endif>

    @if($label !== '')
        <label class="field-label" for="{{ $inputId() }}">
            <strong>{{ $label }}</strong>
            @if($required)
                <span class="required-indicator">*</span>
            @endif
        </label>
    @endif

    <div class="field-input-wrap tssg-amount-input-wrap">
        <span class="tssg-amount-symbol tssg-amount-prefix"
              aria-hidden="true">$</span>

        <input type="text"
               id="{{ $inputId() }}"
               name="{{ $name }}"
               data-field="{{ $name }}"
               class="widefat autosave-field"
               value="{{ $value() }}"
               placeholder="{{ $placeholder }}"
               inputmode="decimal"
               @if($required) required @endif>

        <span class="tssg-amount-symbol tssg-amount-suffix"
              aria-hidden="true">%</span>
    </div>

    @if($hint)
        <p class="field-hint">{{ $hint }}</p>
    @endif

</div>
