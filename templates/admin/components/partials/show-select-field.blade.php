<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/show-select-field.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- The label over the select, shared by the show select's two
     shapes: inside its own form, and alone inside a toolbar's. --}}

<div class="filter-dropdown">
    <label for="{{ $id }}" class="filter-label">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}" class="filter-select">
        @foreach($options as $value => $text)
            <option value="{{ $value }}" {{ (string) $value === $selected ? 'selected' : '' }}>{{ $text }}</option>
        @endforeach
    </select>
</div>
