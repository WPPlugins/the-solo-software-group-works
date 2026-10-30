<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-amount-field.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr {{ $attributes }} @if($hidden) style="display:none" @endif>
    <th scope="row">
        <label for="{{ $settingKey }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <div class="field text-field tssg-amount-field tssg-setting-amount-field"
             data-type="{{ $mode }}"
             @if($percentField) data-percent-field="{{ $percentField }}" @endif>
            <div class="field-input-wrap tssg-amount-input-wrap">
                <span class="tssg-amount-symbol tssg-amount-prefix" aria-hidden="true">$</span>
                <input type="text"
                       id="{{ $settingKey }}"
                       name="settings[{{ $settingKey }}]"
                       value="{{ $displayValue() }}"
                       data-autosave-key="{{ $settingKey }}"
                       class="widefat autosave-setting"
                       placeholder="{{ $placeholder }}"
                       inputmode="decimal">
                <span class="tssg-amount-symbol tssg-amount-suffix" aria-hidden="true">%</span>
            </div>
        </div>

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
