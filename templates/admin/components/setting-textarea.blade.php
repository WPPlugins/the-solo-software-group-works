<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-textarea.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <div class="textarea-wrapper">
            <textarea
                id="{{ $id }}"
                name="{{ $name }}"
                rows="{{ $rows }}"
                @if($autosaveKey) data-{{ $saveAttr }}="{{ $autosaveKey }}" @endif
                data-original="{{ $value }}"
                class="widefat {{ $class }} @if($autosaveKey) autosave-setting @endif"
                {{ $attributes }}>{{ $value }}</textarea>

            <button type="button" class="textarea-clear" title="Clear" style="display:none;">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
            <button type="button" class="textarea-revert" title="Revert changes" style="display:none;">
                <span class="dashicons dashicons-backup"></span>
            </button>
        </div>

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>
