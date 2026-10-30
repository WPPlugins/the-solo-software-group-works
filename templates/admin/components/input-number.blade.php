<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/input-number.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">
    @if($label)
        <label class="field-label" for="{{ $name }}">
            <strong>{{ $label }}</strong>
        </label>
    @endif

    <input
        type="number"
        id="{{ $name }}"
        name="{{ $name }}"
        value="{{ $value() }}"
        data-field="{{ $name }}"
        class="{{ $inputClass() }}"
        @if($min !== null) min="{{ $min }}" @endif
        @if($max !== null) max="{{ $max }}" @endif
        @if($step !== null) step="{{ $step }}" @endif
        @if($placeholder) placeholder="{{ $placeholder }}" @endif
    >

    @include('admin.components.partials.hint')
    @include('admin.components.partials.field-error')
</div>
