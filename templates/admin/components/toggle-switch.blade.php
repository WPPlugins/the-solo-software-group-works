<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/toggle-switch.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    On/off switch. The checkbox is the track and its ::before the
    thumb (components.css); the hidden 0 ahead of it posts the off
    state for a plain form, as TriggerActive's does.

    Variables from ToggleSwitch.php:
      $name, $inputId, $label, $variant ('plain' | 'bell'),
      $disabled, $disabledReason, $isChecked(), $inputAttrName()
--}}

<div class="{{ $wrapperClass() }}">
    <label class="tssg-switch" for="{{ $inputId }}">
        <input type="hidden" name="{{ $name }}" value="0">
        <input type="checkbox"
               role="switch"
               id="{{ $inputId }}"
               name="{{ $name }}"
               value="1"
               data-{{ $inputAttrName() }}="{{ $name }}"
               class="{{ $inputClass() }}"
               {{ $isChecked() ? 'checked' : '' }}
               {{ $disabled ? 'disabled' : '' }}
               {{ $attributes }}>
        @if($variant === 'bell')
            <span class="tssg-switch__bell" aria-hidden="true"><x-tssg.icon name="bell" /></span>
        @endif
        @if($label)
            <span class="tssg-switch__label">{{ $label }}</span>
        @endif
    </label>

    @include('admin.components.partials.hint')

    @if($showsDisabledReason())
        <span class="field-hint tssg-switch-disabled-hint">{{ $disabledReason }}</span>
    @endif

    @include('admin.components.partials.field-error')
</div>
