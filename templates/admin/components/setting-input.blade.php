<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-input.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
        @if($required)
            <span class="tssg-setting-required">{{ __('* Required', 'the-solo-software-group-works') }}</span>
        @endif
    </th>
    <td class="setting-field">
        @if($isSecret())
            {{-- A secret's field: a saved key is its last four and Replace. --}}
            <x-tssg.secret-input
                :id="$id"
                :label="$label"
                :saved="$secretSaved"
                :ends="$secretEnds"
                :name="$name"
                :autosave-key="$autosaveKey"
                :save-attr="$saveAttr"
                :placeholder="$placeholder"
                :input-class="$class"
                :remove-name="$secretRemoveName"
            />
        @else
            <input
                type="{{ $type }}"
                id="{{ $id }}"
                name="{{ $name }}"
                value="{{ $value }}"
                @if($placeholder) placeholder="{{ $placeholder }}" @endif
                @if($autosaveKey) data-{{ $saveAttr }}="{{ $autosaveKey }}" @endif
                class="{{ $class }} @if($autosaveKey) autosave-setting @endif"
                {{ $attributes }}>
        @endif

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
