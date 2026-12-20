<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/sections/residential-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{-- Address vars ($addresses, $addressCount, $availableRoles) passed by AbstractEditController --}}

<x-tssg.section title="Client Details">

    {{-- Status --}}
    <x-tssg.select
        :model="$model"
        name="status"
        label="Status"
        header="Select Status"
        :options="$model->statuses()" />

    {{-- Name --}}
    <div class="form-row">
        <div class="form-col">
            <x-tssg.field :model="$model" name="first_name" label="First Name" placeholder="John" />
        </div>
        <div class="form-col">
            <x-tssg.field :model="$model" name="last_name" label="Last Name" placeholder="Smith" />
        </div>
    </div>

    {{-- Email + verification + marketing pills --}}
    <div class="field-with-status" data-status-type="email">
        <x-tssg.field :model="$model" name="email" type="email" label="Email Address" placeholder="john@example.com" hint="A new client receives the welcome email once an address or a phone number is saved (Auto Welcome, Settings > Communication)." />
        <x-tssg.contact-status channel="email"
            :record="$model"
            :is-draft="$model->isDraft()" />
        <x-tssg.record-send-email :record="$model" variant="envelope" />
        <x-tssg.contact-status channel="marketing"
            :record="$model"
            :is-draft="$model->isDraft()" />
    </div>

    {{-- Phone + status --}}
    <div class="field-with-status" data-status-type="phone">
        <x-tssg.field name="phone" label="Phone" type="tel" :model="$model" placeholder="(555) 123-4567" />
        <x-tssg.contact-status channel="sms"
            :record="$model"
            :is-draft="$model->isDraft()" />
    </div>

    {{-- Address blocks --}}
    <div class="address-section {{ $model->primaryAddressBlank() ? 'is-empty' : '' }}">
        <button type="button" class="address-add-btn address-add-primary" data-add-primary>
            <span class="dashicons dashicons-location"></span>Add an address
        </button>

        <div class="address-blocks-wrap" id="address-blocks-wrap">
            @foreach($addresses as $address)
                <x-tssg.address-block
                    :address="$address"
                    :available-roles="$availableRoles"
                    :total-addresses="$addressCount"
                    :collapsed="true"
                />
            @endforeach
        </div>

        <x-tssg.add-address-button :model="$model" />
    </div>

</x-tssg.section>

{{-- Notes --}}
<x-tssg.section title="Notes">
    <x-tssg.textarea
        :model="$model"
        name="notes"
        placeholder="Add internal notes about this client" />
</x-tssg.section>
