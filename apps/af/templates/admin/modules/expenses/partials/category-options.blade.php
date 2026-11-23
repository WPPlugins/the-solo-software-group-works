<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/category-options.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The options of a Category select a template writes itself (a
    line, the credit modal, the vendor quick-add), from
    AccountOptions::categoryGroups(): a heading a type where the
    chart has both, the plain list where it has one. Core's
    x-tssg.select draws the same shape on its own.

    Variables: $options (id => label, or heading => (id => label)),
    $selected (int, 0 for none)
--}}

@foreach($options as $key => $text)
    @if(is_array($text))
        <optgroup label="{{ $key }}">
            @foreach($text as $accountId => $label)
                <option value="{{ $accountId }}" {{ (int) $selected === (int) $accountId ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </optgroup>
    @else
        <option value="{{ $key }}" {{ (int) $selected === (int) $key ? 'selected' : '' }}>{{ $text }}</option>
    @endif
@endforeach
