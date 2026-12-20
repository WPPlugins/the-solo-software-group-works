<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/recipients.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Several people in one field. The hidden field is the value; the
    chips are drawn from it by recipients.js, which also starts the
    combobox, so the select carries no data-searchable of its own. The
    search is quiet (data-remote-quiet): its list opens once a name is
    being typed, never on a click into the box.
    The label names the hidden field, where a save's flash looks for
    it, and the combobox takes the same words as its aria-label.
    $end, a slot, stands at the end of the box, after the typing box:
    the email modal's Client picker.
--}}

<div class="field tssg-recipients" data-recipients @if(!$typed) data-recipients-typed="false" @endif>

    <label for="{{ $id }}" class="field-label" data-recipients-label>
        <strong>{{ $label }}</strong>
    </label>

    <div class="tssg-recipients__box" data-recipients-box>
        <span class="tssg-recipients__chips" data-recipients-chips></span>

        <select id="{{ $searchId() }}"
                class="tssg-recipients__search"
                data-recipients-search
                @if($hasSearch()) data-remote-action="{{ $searchAction }}" data-remote-min="{{ $searchMin }}" data-remote-quiet="true" @endif
                aria-label="{{ $label }}"
                @if($disabled) disabled @endif>
            <option value="">{{ $placeholder }}</option>
        </select>

        @isset($end)
            <span class="tssg-recipients__end">{{ $end }}</span>
        @endisset
    </div>

    <input type="hidden"
           id="{{ $id }}"
           name="{{ $name }}"
           value="{{ $json() }}"
           data-recipients-value
           @if($autosave) data-field="{{ $name }}" @endif
           {{ $attributes }}>

    @include('admin.components.partials.hint')
</div>
