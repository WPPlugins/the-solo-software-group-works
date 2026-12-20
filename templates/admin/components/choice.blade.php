<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/choice.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One answer of a ChoiceList. The row is the label; components.css
    draws the radio in the product's skin and the row's edge in navy
    while it is the one chosen.

    A badge, where the page gives one, stands beside the label, in a
    line of its own with it so the label's text stays the label's.

    Variables from Choice.php:
      $name, $value, $label, $note, $checked, $inputAttr, $inputId,
      $disabled, $badge
--}}

<label {{ $attributes->merge(['class' => 'tssg-choice']) }}>
    <input type="radio"
           class="tssg-choice__input"
           id="{{ $inputId }}"
           name="{{ $name }}"
           value="{{ $value }}"
           data-{{ $inputAttr }}="{{ $name }}"
           {{ $checked ? 'checked' : '' }}
           {{ $disabled ? 'disabled' : '' }}>
    <span class="tssg-choice__body">
        @if($badge !== null)
            <span class="tssg-choice__head">
                <span class="tssg-choice__label" data-choice-label>{{ $label }}</span>
                <span class="tssg-badge tssg-choice__badge">{{ $badge }}</span>
            </span>
        @else
            <span class="tssg-choice__label" data-choice-label>{{ $label }}</span>
        @endif
        @if($note !== null)
            <span class="tssg-choice__note" data-choice-note>{{ $note }}</span>
        @endif
        @if($slot->isNotEmpty())
            <span class="tssg-choice__extra">{{ $slot }}</span>
        @endif
    </span>
</label>
