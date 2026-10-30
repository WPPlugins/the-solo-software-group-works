<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-toggle-switch.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- The setting-checkbox row with a switch for the box. It keeps
     tssg-checkbox-row, so settings.css lays it out the same way on
     a phone; tssg-switch-row is the hook components.css uses to
     place the bell. The hidden 0 ahead of the switch posts the off
     state for a plain form, as TriggerActive's does; it carries no
     autosave key, so the autosave path never sees it. --}}

<tr class="tssg-checkbox-row tssg-switch-row tssg-switch-row--{{ $variant }}">
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <input type="hidden" name="{{ $name }}" value="0">
        <input
            type="checkbox"
            role="switch"
            id="{{ $id }}"
            name="{{ $name }}"
            value="1"
            @if($autosaveKey) data-autosave-key="{{ $autosaveKey }}" @endif
            class="tssg-switch__input @if($autosaveKey) autosave-setting @endif"
            {{ $checked ? 'checked' : '' }}
            {{ $attributes }}>
        @if($variant === 'bell')
            <span class="tssg-switch__bell" aria-hidden="true"><x-tssg.icon name="bell" /></span>
        @endif
        <label class="tssg-checkbox-desc" for="{{ $id }}">{{ $description ?? $slot }}</label>

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
