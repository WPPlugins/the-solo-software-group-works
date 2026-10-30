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
        @if($isRevealable())
            {{-- Secret inputs opt out of password managers so autosave never triggers save-credential prompts. --}}
            <div class="tssg-revealable">
                <input
                    type="{{ $type }}"
                    id="{{ $id }}"
                    name="{{ $name }}"
                    value="{{ $value }}"
                    autocomplete="off"
                    data-lpignore="true"
                    data-1p-ignore
                    data-bwignore
                    @if($placeholder) placeholder="{{ $placeholder }}" @endif
                    @if($autosaveKey) data-{{ $saveAttr }}="{{ $autosaveKey }}" @endif
                    class="{{ $class }} @if($autosaveKey) autosave-setting @endif"
                    {{ $attributes }}>

                <button type="button"
                        class="tssg-btn-inline tssg-reveal-toggle"
                        data-target="{{ $id }}"
                        aria-label="Show value"
                        aria-pressed="false">
                    Show
                </button>
            </div>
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
