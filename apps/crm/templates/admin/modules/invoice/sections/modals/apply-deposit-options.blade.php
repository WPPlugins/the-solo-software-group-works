<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/modals/apply-deposit-options.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Option list for the Apply Deposit select, split out so the invoice
    edit page can refresh it after a money action without re-rendering
    (and re-binding) the modal. The refresh swaps the inner html of
    #tssg-apply-deposit-select.

    Variables:
      $applicableDeposits  list of {id, reference, amount, status,
                           linked_to} (InvoiceEditController)
--}}

<option value="">Choose a deposit to apply</option>
@foreach($applicableDeposits as $deposit)
    <option value="{{ $deposit['id'] }}"
            data-ref="{{ $deposit['reference'] }}"
            data-linked="{{ $deposit['linked_to'] }}">
        {{ $deposit['reference'] }} - {{ $deposit['amount'] }} ({{ $deposit['status'] }}{{ $deposit['linked_to'] !== '' ? ', applied to ' . $deposit['linked_to'] : '' }})
    </option>
@endforeach
