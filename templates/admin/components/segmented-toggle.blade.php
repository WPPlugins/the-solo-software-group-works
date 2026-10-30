<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/segmented-toggle.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">

    @if($label)
        <label class="field-label"
               id="{{ $inputId }}-label"
               for="{{ $inputId }}">
            <strong>{{ $label }}</strong>
        </label>
    @endif

    <div class="tssg-segmented-toggle {{ $toggleClass }}"
         role="radiogroup"
         @if($label) aria-labelledby="{{ $inputId }}-label" @endif
         data-toggle-name="{{ $name }}"
         data-toggle-attr="{{ $inputAttrName() }}">

        @foreach($options as $value => $text)
            <button type="button"
                    class="tssg-segmented-toggle__option {{ $isActive($value) ? 'is-active' : '' }}"
                    role="radio"
                    aria-checked="{{ $isActive($value) ? 'true' : 'false' }}"
                    data-toggle-value="{{ $value }}">
                {{ $text }}
            </button>
        @endforeach

    </div>

    {{-- Hidden input is the actual save target. The data-attr
         name is configurable so per-row contexts can route
         saves through their own TSSGSave listener instead of
         the page-level model-save listener. Default 'field'
         matches every existing caller. --}}
    <input type="hidden"
           id="{{ $inputId }}"
           name="{{ $name }}"
           value="{{ $currentValue() }}"
           data-{{ $inputAttrName() }}="{{ $name }}"
           @foreach($dataExtras as $key => $val)
               data-{{ $key }}="{{ $val }}"
           @endforeach
           class="{{ $inputClass() }}">

    {{-- Per-option hints: one line per option, only the active
         one visible. Inline display:none because the hint class
         forces display and would beat the hidden attribute.
         segmented-toggle.js swaps them on selection. --}}
    @foreach($optionHints as $value => $hintText)
        <span class="field-hint"
              data-toggle-hint="{{ $value }}"
              @if(!$isActive($value)) style="display:none" @endif>{{ $hintText }}</span>
    @endforeach

    @include('admin.components.partials.hint')
    @include('admin.components.partials.field-error')

</div>
