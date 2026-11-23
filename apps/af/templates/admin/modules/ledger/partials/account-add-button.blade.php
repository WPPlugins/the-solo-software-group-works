<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/account-add-button.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Add button at a group's upper right on the Chart tab, in the
    header's Add New look (header.css draws .tssg-add-new-btn on every
    page); ledger.js opens the quick-add modal for its type. On a phone
    the label shortens to Add through the header's short-label pair,
    the heading beside it naming the type, and the full label stays
    the button's name. Variables: $type, $label, $url (the signed Add
    New link More options opens) and $reload, set on the type page,
    whose paged list reloads after a create.
--}}

<button type="button"
        class="tssg-add-new-btn tssg-add-new-btn--direct tssg-ledger-add-account"
        data-type="{{ $type }}"
        data-new-url="{!! esc_url($url) !!}"
        @if(!empty($reload)) data-reload="1" @endif
        aria-label="{{ $label }}">
    <span class="tssg-add-new-icon" aria-hidden="true"><span class="dashicons dashicons-plus"></span></span>
    <span class="tssg-add-new-label"><span class="tssg-add-new-label-full">{{ $label }}</span><span class="tssg-add-new-label-short">Add</span></span>
</button>
