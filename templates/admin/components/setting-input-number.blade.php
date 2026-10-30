<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-input-number.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <input
            type="number"
            id="{{ $id }}"
            name="{{ $name }}"
            value="{{ $value }}"
            @if($autosaveKey) data-autosave-key="{{ $autosaveKey }}" @endif
            @if($min !== null) min="{{ $min }}" @endif
            @if($max !== null) max="{{ $max }}" @endif
            @if($step !== null) step="{{ $step }}" @endif
            @if($placeholder) placeholder="{{ $placeholder }}" @endif
            class="regular-text autosave-setting">

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
