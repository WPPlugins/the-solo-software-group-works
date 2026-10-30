<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/field.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">

    <label for="{{ $name }}" class="field-label">
        <strong>{{ $label }}</strong>
        @if($required)
            <span class="field-required"
                  aria-hidden="true">*</span>
        @endif
    </label>

    <input
        type="{{ $effectiveType() }}"
        id="{{ $name }}"
        name="{{ $name }}"
        value="{{ $value() }}"
        placeholder="{{ $placeholder }}"
        @if($autosave) data-field="{{ $name }}" @else data-schedule-field="{{ $name }}" @endif
        class="{{ $inputClass() }}"
        @if($required) required @endif
        @if($dataFormat())
            data-format="{{ $dataFormat() }}"
        @endif
        @if($inputMode())
            inputmode="{{ $inputMode() }}"
        @endif
        {{ $attributes }}>

    @include('admin.components.partials.hint')
    @include('admin.components.partials.field-error')
</div>
