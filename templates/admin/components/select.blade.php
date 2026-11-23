<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/select.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">
    <label for="{{ $name }}" class="field-label">
        <strong>{{ $label }}</strong>
    </label>

    <select
        id="{{ $name }}"
        name="{{ $name }}"
        @if($autosave) data-field="{{ $name }}" @else data-schedule-field="{{ $name }}" @endif
        class="{{ $inputClass() }}"
        @if($searchable) data-searchable="true" @endif
        @if($emptyText) data-empty-text="{{ $emptyText }}" @endif
        @if($remoteAction) data-remote-action="{{ $remoteAction }}" data-remote-min="{{ $remoteMin }}" @endif
        @if($addNewJson()) data-add-new='{{ $addNewJson() }}' @endif
        @if($disabled) disabled @endif
        {{ $attributes }}>

        @if($header)
            <option value="">{{ $header }}</option>
        @endif

        @foreach($options as $optionValue => $text)
            @if(is_array($text))
                <optgroup label="{{ $optionValue }}">
                    @foreach($text as $groupValue => $groupText)
                        <option
                            value="{{ $groupValue }}"
                            {{ $value() == $groupValue
                                ? 'selected' : '' }}>
                            {{ $groupText }}
                        </option>
                    @endforeach
                </optgroup>
            @else
                <option
                    value="{{ $optionValue }}"
                    {{ $value() == $optionValue
                        ? 'selected' : '' }}>
                    {{ $text }}
                </option>
            @endif
        @endforeach

        @if($creatable)
            <option value="__new__">
                + Add New...
            </option>
        @endif

    </select>

    @if($creatable)
        <div class="tssg-creatable-wrap"
             style="display: none;">
            <div class="field-input-wrap">
                <input type="text"
                       class="widefat autosave-field
                           tssg-creatable-input"
                       placeholder="Type new value..."
                       autocomplete="off">
                <button type="button"
                        class="field-clear-btn
                            tssg-creatable-cancel
                            is-visible"
                        title="Cancel"
                        aria-label="Cancel"
                        tabindex="-1">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
        </div>
    @endif

    @include('admin.components.partials.hint')
    @include('admin.components.partials.field-error')
</div>
