<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/setup-account-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    One account the business pays from or is paid into, as the
    Accounts step lists it once it is made: its name and its kind.
    Before Finish a row carries Remove, which takes back an account
    made by mistake (tssg_af_setup_account_remove); nothing has
    posted yet, so nothing is lost. After Finish an account is
    renamed or archived on its own page.

    Variables:
      $account (array) account_id, name, kindLabel, removable
--}}

<li class="tssg-setup-chart__row tssg-setup-account">
    <span class="tssg-setup-chart__name">{{ $account['name'] }}</span>
    <span class="tssg-setup-account__about">
        <span class="tssg-setup-chart__note">{{ $account['kindLabel'] }}</span>
        @if($account['removable'])
            <button type="button"
                    class="tssg-link tssg-setup-account__remove"
                    data-setup-account-remove="{{ $account['account_id'] }}"
                    aria-label="Remove {{ $account['name'] }}">Remove</button>
        @endif
    </span>
</li>
