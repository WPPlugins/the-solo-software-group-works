<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/sections/commercial-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{-- Vars: $model, $addresses, $addressCount, $availableRoles,
           $contacts, $contactCount, $relations, $relationTypes --}}

<x-tssg.section title="Company Details">

    {{-- Status --}}
    <x-tssg.select
        :model="$model"
        name="status"
        label="Status"
        header="Select Status"
        :options="$model->statuses()" />

    {{-- Company Name --}}
    <x-tssg.field :model="$model" name="company_name" label="Company Name" placeholder="Acme Corporation" />

    {{-- DBA (toggle) --}}
    <div class="field-toggle-wrap {{ ($model->dba ?? '') !== '' ? 'is-open' : '' }}">
        <a href="#" class="field-toggle-link"><x-tssg.icon name="plus" />DBA</a>
        <div class="field-toggle-field">
            <x-tssg.field :model="$model" name="dba" label="DBA" placeholder="Doing Business As" hint="Preferred display name if different from legal name" />
        </div>
    </div>

    {{-- Company Type --}}
    <x-tssg.select
        :model="$model"
        name="company_type"
        label="Company Type"
        header="Select Type"
        :options="$model->companyTypes()" />

    {{-- EIN/TIN --}}
    <x-tssg.field :model="$model" name="ein_tin" label="EIN / TIN" placeholder="12-3456789" hint="Employer Identification Number or Tax ID" />

    {{-- Company-level Email + verification + marketing pills --}}
    <div class="field-with-status" data-status-type="email">
        <x-tssg.field :model="$model" name="email" type="email" label="Company Email" placeholder="info@company.com" hint="Used when no verified primary contact email. A new client receives the welcome email once a way to reach them is saved (Auto Welcome, Settings > Communication)." />
        <x-tssg.contact-status channel="email"
            :record="$model"
            :is-draft="$model->isDraft()" />
        <x-tssg.record-send-email :record="$model" variant="envelope" />
        <x-tssg.contact-status channel="marketing"
            :record="$model"
            :is-draft="$model->isDraft()" />
    </div>

    {{-- Company-level Phone + status --}}
    <div class="field-with-status" data-status-type="phone">
        <x-tssg.field name="phone" label="Company Phone" type="tel" :model="$model" placeholder="(555) 123-4567" hint="Used when no opted-in primary contact phone" />
        <x-tssg.contact-status channel="sms"
            :record="$model"
            :is-draft="$model->isDraft()" />
    </div>

    {{-- Fax (toggle) --}}
    <div class="field-toggle-wrap {{ ($model->fax ?? '') !== '' ? 'is-open' : '' }}">
        <a href="#" class="field-toggle-link"><x-tssg.icon name="plus" />Add Fax</a>
        <div class="field-toggle-field">
            <x-tssg.field name="fax" label="Fax" type="tel" :model="$model" placeholder="(555) 123-4568" />
        </div>
    </div>

</x-tssg.section>

{{-- Contacts --}}
<x-tssg.section title="Contacts">
    <div class="contact-blocks-wrap" id="contact-blocks-wrap">
        @forelse($contacts as $contact)
            <x-tssg.contact-block
                :contact="$contact"
                :total-contacts="$contactCount"
                :collapsed="true"
            />
        @empty
            <p class="contact-blocks-empty" id="contacts-empty-msg">
                No company contacts yet
            </p>
        @endforelse
    </div>

    <x-tssg.add-contact-button :model="$model" :contact-count="$contactCount" />
</x-tssg.section>

{{-- Related Companies --}}
<x-tssg.section title="Related Companies">
    <div class="related-companies-list" id="related-companies-list">
        @forelse($relations as $rel)
            <div class="related-company-row" data-relation-id="{{ $rel['id'] }}">
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-client-commercial&id=' . $rel['related_id'])) !!}"
                   class="related-company-name">
                    {{ $rel['related_title'] }}
                </a>
                <span class="related-company-type">{{ $rel['type_label'] }}</span>
                <button type="button"
                        class="related-company-remove"
                        data-relation-id="{{ $rel['id'] }}"
                        title="Remove relationship">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
        @empty
            <p class="related-company-empty" id="related-empty-msg">
                No related companies yet
            </p>
        @endforelse
    </div>

    {{-- Inline add form (hidden by default) --}}
    <div class="related-company-form" id="related-company-form" style="display:none">
        <div class="related-company-search-wrap">
            <input type="text"
                   id="related-company-search"
                   class="widefat autosave-field"
                   placeholder="Search companies..."
                   autocomplete="off">
            <div class="related-company-results" id="related-company-results" hidden></div>
        </div>

        <select id="related-company-type" class="widefat autosave-field">
            @foreach($relationTypes as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        <div class="tssg-btn-row">
            <button type="button" class="related-company-add-btn" id="related-company-add-btn" disabled>
                Add
            </button>
            <button type="button" class="related-company-cancel-btn" id="related-company-cancel-btn">
                Cancel
            </button>
        </div>
    </div>

    <a href="#"
       class="add-related-company-link"
       id="add-related-company-btn"
       data-client-id="{{ $model->id }}">
        <x-tssg.icon name="plus" />Add Related Company
    </a>
</x-tssg.section>

{{-- Addresses --}}
<x-tssg.section title="Addresses">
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
