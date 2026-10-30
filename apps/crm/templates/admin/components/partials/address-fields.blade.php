<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/address-fields.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Address form fields partial.
    Used by address-block.blade.php and the JS injection template
    in add-address-button.blade.php.

    Fields are ordered the way a written address reads:
    street, unit, city, state, postal, country.

    autocomplete is off on every field so the browser's saved-address
    suggestions do not cover the searchable dropdowns or the postal
    autofill.

    Variables:
      $addressId      int|string   Real ID or '__ADDR_ID__' for template
      $address        Address|null Real model or null for template mode
      $countries      array        Country code => name
      $states         array        State code => name (for current country)
      $defaultCountry string       Fallback country code
--}}

{{-- Street --}}
<div class="field">
    <label class="field-label">Street</label>
    <input type="text"
           data-address-field="street"
           data-address-id="{{ $addressId }}"
           value="{{ $address->street ?? '' }}"
           placeholder="123 Main St"
           class="widefat autosave-field"
           autocomplete="off">
</div>

{{-- Street Line 2 (toggle) --}}
<div class="address-street2-wrap {{ ($address->street_2 ?? '') !== '' ? 'is-open' : '' }}">
    <a href="#"
       class="address-street2-toggle"
       data-address-id="{{ $addressId }}"><x-tssg.icon name="plus" />Apt, Suite, Unit</a>

    <div class="field address-street2-field">
        <input type="text"
               data-address-field="street_2"
               data-address-id="{{ $addressId }}"
               value="{{ $address->street_2 ?? '' }}"
               placeholder="Apt 4B, Suite 200, Unit 12"
               class="widefat autosave-field"
               autocomplete="off">
    </div>
</div>

{{-- City --}}
<div class="field">
    <label class="field-label">City</label>
    <input type="text"
           data-address-field="city"
           data-address-id="{{ $addressId }}"
           value="{{ $address->city ?? '' }}"
           placeholder="New York"
           class="widefat autosave-field"
           autocomplete="off">
</div>

{{-- State --}}
<div class="field address-state-field {{ empty($states) ? 'state-text-mode' : 'state-select-mode' }}">
    <label class="field-label">State / Province</label>
    <select data-address-field="state"
            data-address-id="{{ $addressId }}"
            class="widefat autosave-field address-state-select"
            autocomplete="off"
            data-searchable="true"
            @if(empty($states)) style="display:none" @endif>
        <option value="">-- Select state --</option>
        @foreach($states as $code => $name)
            <option value="{{ $code }}"
                {{ (($address->state ?? '') === $code) ? 'selected' : '' }}>
                {{ $name }}
            </option>
        @endforeach
    </select>
    <input type="text"
           data-address-field="state"
           data-address-id="{{ $addressId }}"
           value="{{ empty($states) ? ($address->state ?? '') : '' }}"
           placeholder="State / Province / Region"
           class="widefat autosave-field address-state-input"
           autocomplete="off"
           @if(!empty($states)) style="display:none" @endif>
</div>

{{-- ZIP --}}
<div class="field">
    <label class="field-label">ZIP / Postal Code</label>
    <input type="text"
           data-address-field="zip"
           data-address-id="{{ $addressId }}"
           value="{{ $address->zip ?? '' }}"
           placeholder="10001"
           data-format="postal"
           class="widefat autosave-field"
           autocomplete="off">
</div>

{{-- Country --}}
<div class="field select-field">
    <label class="field-label">Country</label>
    <select data-address-field="country"
            data-address-id="{{ $addressId }}"
            class="widefat autosave-field address-country-select"
            autocomplete="off"
            data-searchable="true">
        <option value="">-- Select country --</option>
        @foreach($countries as $code => $name)
            <option value="{{ $code }}"
                {{ (($address->country ?? $defaultCountry) === $code) ? 'selected' : '' }}>
                {{ $name }}
            </option>
        @endforeach
    </select>
</div>

