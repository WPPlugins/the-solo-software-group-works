<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/textarea.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">
    @if($label)
        <label class="field-label"
               for="{{ $name }}">
            <strong>{{ $label }}</strong>
        </label>
    @endif

    <div class="textarea-wrapper">
        <textarea
            id="{{ $name }}"
            name="{{ $name }}"
            rows="{{ $rows }}"
            placeholder="{{ $placeholder }}"
            data-field="{{ $name }}"
            data-original="{{ $value() }}"
            class="{{ $inputClass() }}"
            {{ $attributes }}>{{ $value() }}</textarea>

        <button type="button"
                class="textarea-clear"
                title="Clear"
                style="display:none;">
            <span class="dashicons dashicons-no-alt"></span>
        </button>
        <button type="button"
                class="textarea-revert"
                title="Revert changes"
                style="display:none;">
            <span class="dashicons dashicons-backup"></span>
        </button>
    </div>

    {{-- Optional content below textarea --}}
    {{ $after ?? '' }}

    @include('admin.components.partials.hint')
    @include('admin.components.partials.field-error')
</div>
