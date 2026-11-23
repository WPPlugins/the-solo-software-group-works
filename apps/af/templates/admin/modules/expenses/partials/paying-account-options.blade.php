<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/paying-account-options.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Paid from options of a modal's own select, as
    AccountOptions::payingAccountGroups() gives them: an account, or a
    heading with the accounts of its kind, drawn as an optgroup.
    $selected is the account the select starts on.
--}}

@foreach($accounts as $key => $entry)
    @if(is_array($entry))
        <optgroup label="{{ $key }}">
            @foreach($entry as $accountId => $name)
                <option value="{{ $accountId }}" {{ (int) $accountId === $selected ? 'selected' : '' }}>{{ $name }}</option>
            @endforeach
        </optgroup>
    @else
        <option value="{{ $key }}" {{ (int) $key === $selected ? 'selected' : '' }}>{{ $entry }}</option>
    @endif
@endforeach
