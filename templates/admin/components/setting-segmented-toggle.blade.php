<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-segmented-toggle.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $settingKey }}">{{ $label }}</label>
    </th>
    <td class="setting-field">

        <div class="tssg-segmented-toggle"
             role="radiogroup"
             aria-label="{{ $label }}"
             data-toggle-name="{{ $settingKey }}"
             data-toggle-attr="autosave-key">

            @foreach($options as $optionValue => $optionLabel)
                <button type="button"
                        class="tssg-segmented-toggle__option {{ $isActive($optionValue) ? 'is-active' : '' }}"
                        role="radio"
                        aria-checked="{{ $isActive($optionValue) ? 'true' : 'false' }}"
                        data-toggle-value="{{ $optionValue }}">
                    {{ $optionLabel }}
                </button>
            @endforeach

        </div>

        {{-- Hidden input is the save target: segmented-toggle.js
             sets the value and fires change; settings-save.js
             posts tssg_autosave_setting from the change. --}}
        <input type="hidden"
               id="{{ $settingKey }}"
               name="settings[{{ $settingKey }}]"
               value="{{ $currentValue() }}"
               data-autosave-key="{{ $settingKey }}"
               class="autosave-setting">

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

    </td>
</tr>
