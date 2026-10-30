<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-checkbox.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Dual presentation, one markup: desktop renders the classic
     form-table row; on mobile settings.css promotes the cells
     with display:contents and lays the row out as a grid
     (checkbox, tap label, then the description as a hint). The
     description is a label bound to the input, so it and the th
     label both toggle the checkbox. --}}

<tr class="tssg-checkbox-row">
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <input
            type="checkbox"
            id="{{ $id }}"
            name="{{ $name }}"
            value="1"
            @if($autosaveKey) data-autosave-key="{{ $autosaveKey }}" @endif
            class="@if($autosaveKey) autosave-setting @endif"
            {{ $checked ? 'checked' : '' }}
            {{ $attributes }}>
        <label class="tssg-checkbox-desc" for="{{ $id }}">{{ $description ?? $slot }}</label>

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
