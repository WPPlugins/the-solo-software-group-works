<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/toggle-pills.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A set of on and off answers as pills (COMPONENTS.md, Toggle pills).
    The group is labelled by the page's own line where it names one;
    components.css draws each pill, navy while its checkbox is on.

    Variables from TogglePills.php:
      $options, $inputAttr, $labelledBy, $even, isOn()
--}}

<div {{ $attributes->class(['tssg-toggle-pills', 'tssg-toggle-pills--even' => $even]) }}
     role="group"
     @if($labelledBy !== null) aria-labelledby="{{ $labelledBy }}" @endif>
    @foreach($options as $value => $word)
        <label class="tssg-toggle-pill">
            <input type="checkbox"
                   class="tssg-toggle-pill__input"
                   value="{{ $value }}"
                   data-{{ $inputAttr }}
                   @checked($isOn($value))>
            <span class="tssg-toggle-pill__word">{{ $word }}</span>
        </label>
    @endforeach
</div>
