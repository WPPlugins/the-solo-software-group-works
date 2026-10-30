<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-select.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <select
            id="{{ $id }}"
            name="{{ $name }}"
            @if($autosaveKey) data-autosave-key="{{ $autosaveKey }}" @endif
            @if($searchable) data-searchable="true" @endif
            class="@if($autosaveKey) autosave-setting @endif"
            {{ $attributes }}>

            @foreach($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" {{ $value == $optionValue ? 'selected' : '' }}>
                    {{ $optionLabel }}
                </option>
            @endforeach

        </select>

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
