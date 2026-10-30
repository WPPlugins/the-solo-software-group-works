<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/checkbox.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">
    <label>
        <input type="checkbox"
               id="{{ $name }}"
               name="{{ $name }}"
               value="1"
               {{ $isChecked() ? 'checked' : '' }}
               data-field="{{ $name }}"
               class="{{ $inputClass() }}"
               {{ $attributes }}>
        @if($label)
            <strong>{{ $label }}</strong>
        @endif
    </label>

    @include('admin.components.partials.hint')
    @include('admin.components.partials.field-error')
</div>
