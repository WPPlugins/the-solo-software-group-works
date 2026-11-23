<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/add-address-button.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@if(!empty($unassignedRoles))

<div class="add-address-actions"
     data-states="{{ $statesJson }}"
     data-default-country="{{ $defaultCountry }}">

    @foreach($unassignedRoles as $role => $meta)
        <button type="button"
                class="address-add-btn add-address-link"
                data-role="{{ $role }}"
                data-label="{{ $meta['shortLabel'] }}">
            <span class="dashicons dashicons-location"></span>{{ $meta['linkText'] }}
        </button>
    @endforeach

</div>

{{-- Hidden template for JS add-link restoration.
     JS clones the content when a role is merged back or its
     block deleted, replacing placeholders:
       __ROLE__   → role name (billing, shipping, etc.)
       __LABEL__  → short label (Billing, Shipping, etc.)
       __TEXT__   → full link text
--}}
<template id="add-address-link-template">
    <button type="button"
            class="address-add-btn add-address-link"
            data-role="__ROLE__"
            data-label="__LABEL__">
        <span class="dashicons dashicons-location"></span>__TEXT__
    </button>
</template>

{{-- Hidden template for JS address block injection.
     JS clones the content and replaces placeholders:
       __ADDR_ID__  → real DB address ID
       __ROLE__     → role name (billing, shipping, etc.)
       __LABEL__    → human label (Billing, Shipping, etc.)
       __UID__      → unique block ID (addr-timestamp)
--}}
<template id="address-block-template">
    <div class="address-block address-block--new"
         id="__UID__"
         data-address-id="__ADDR_ID__"
         data-is-primary="0"
         data-address-roles="__ROLE__"
         data-default-country="{{ $defaultCountry }}">

        <div class="address-block__header" data-toggle="__UID__-body">
            <div class="address-block__header-left">
                <span class="address-block__chevron is-open">
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </span>
                <span class="address-block__label"
                      role="button"
                      tabindex="0"
                      aria-expanded="true"
                      aria-controls="__UID__-body">__LABEL__ Address</span>
            </div>
            <div class="address-block__header-right">
                <button type="button"
                        class="address-block__delete"
                        data-address-id="__ADDR_ID__"
                        data-role="__ROLE__"
                        data-label="__LABEL__ Address"
                        title="Remove address">
                    <span class="dashicons dashicons-trash"></span>
                </button>
            </div>
        </div>

        <div class="address-block__body" id="__UID__-body">
            <div class="address-block__fields"
                 data-address-type="__ROLE__"
                 data-states="{{ $statesJson }}"
                 data-default-country="{{ $defaultCountry }}">

                @include('admin.components.partials.address-fields', [
                    'addressId'      => '__ADDR_ID__',
                    'address'        => null,
                    'countries'      => $countries,
                    'states'         => $defaultStates,
                    'defaultCountry' => $defaultCountry,
                ])

            </div>
        </div>
    </div>
</template>

@endif
