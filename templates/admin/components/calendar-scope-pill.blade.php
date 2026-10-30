<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-scope-pill.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Whose schedule to show. A native select, so a phone opens its own
    picker; the pill is only the skin. Renders nothing for a viewer
    whose boundary is fixed.
--}}

@if($shouldShow())
    <label class="tssg-calendar-scope" for="{{ $selectId }}">
        <span class="screen-reader-text">Whose schedule</span>
        <select id="{{ $selectId }}"
                class="tssg-calendar-scope__select"
                data-calendar-pref="scope">
            @foreach($options as $value => $optionLabel)
                <option value="{{ $value }}" @selected($isCurrent((string) $value))>{{ $optionLabel }}</option>
            @endforeach
        </select>
    </label>
@endif
