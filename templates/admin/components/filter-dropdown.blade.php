<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/filter-dropdown.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div @class(['filter-dropdown', 'tssg-filter' => $list, $extraClass => $extraClass !== ''])>
    @if($label)
        <label for="{{ $id }}" class="filter-label">{{ $label }}</label>
    @endif

    <select id="{{ $id }}" name="{{ $name }}" class="filter-select" {{ $attributes }}>
        <option value="" {{ $selected === '' ? 'selected' : '' }}>
            {{ $placeholder }}
        </option>

        @foreach($options as $value => $label)
            <option value="{{ $value }}" {{ $selected == $value ? 'selected' : '' }}>
                {{ $label }}
            </option>
        @endforeach
    </select>
</div>