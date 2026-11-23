<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-select.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        {{-- A setting an app holds fixed is shown, not edited: no
             autosave wiring, so nothing posts it. --}}
        @if($held)
            <input type="text"
                   id="{{ $id }}"
                   value="{{ $chosenLabel() }}"
                   class="widefat"
                   readonly
                   aria-readonly="true">

            <p class="description">{{ $held }}</p>
        @else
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
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
