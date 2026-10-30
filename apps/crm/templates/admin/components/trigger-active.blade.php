<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/trigger-active.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Trigger activation checkbox.

    Variables from TriggerActive.php:
      $model           (AbstractMessage)
      $name            (string) field name
      $slugEvent       (string|null) event description
      $disabled        (bool) greyed out when true
      $disabledReason  (string|null) why disabled
      $hidden          (bool) hide for custom notifiers
--}}

@if(!$hidden)
    <div class="{{ $wrapperClass() }}
        {{ $disabled ? 'is-disabled' : '' }}">

        <label class="tssg-trigger-label"
               for="{{ $name }}">
            <input type="hidden"
                   name="{{ $name }}"
                   value="0">
            <input type="checkbox"
                   id="{{ $name }}"
                   name="{{ $name }}"
                   value="1"
                   data-field="{{ $name }}"
                   class="{{ $inputClass() }}"
                   {{ $checked() ? 'checked' : '' }}
                   {{ $disabled ? 'disabled' : '' }}>

            @if($slugEvent)
                <span class="tssg-trigger-text">
                    Send this message for event:
                    <em>{{ $slugEvent }}</em>
                </span>
            @else
                <span class="tssg-trigger-text">
                    Active
                </span>
            @endif
        </label>

        @if($disabled && $disabledReason)
            <span class="field-hint
                tssg-trigger-disabled-hint">
                {{ $disabledReason }}
            </span>
        @endif

        @include(
            'admin.components.partials.field-error'
        )
    </div>
@endif
