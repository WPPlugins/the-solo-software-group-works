<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-address.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Settings address component.

    Uses data-autosave-key attributes (settings pattern) rather than
    data-address-field (model address pattern). Fields save via
    settings-save.js -> SettingsSaveHandler.

    Fields are ordered the way a written address reads: street, unit,
    city, state, postal, country. Same order as the model address
    partial, so the two never read differently.

    The .address-component wrapper and .address-country-select class are
    shared with the model address component so that address-validation.js
    provides the country->state cascade and searchable select enhancement.

    Keys follow the convention: {group}_{field}
    e.g. company_street, company_city.
--}}

<div class="address-component"
     data-states="{{ $statesJson }}"
     data-default-country="{{ $defaultCountry }}">

    @if($label)
        <h4 class="address-section-label">{{ $label }}</h4>
    @endif

    <table class="form-table" role="presentation">

        {{-- Street --}}
        <tr>
            <th scope="row">
                <label for="setting_{{ $group }}_street">Street</label>
            </th>
            <td class="setting-field">
                <input
                    type="text"
                    id="setting_{{ $group }}_street"
                    name="{{ $group }}_street"
                    data-autosave-key="{{ $group }}_street"
                    value="{{ $street }}"
                    placeholder="123 Main St"
                    class="regular-text autosave-setting"
                    autocomplete="street-address">
            </td>
        </tr>

        {{-- Street line 2 --}}
        <tr>
            <th scope="row">
                <label for="setting_{{ $group }}_street_2">Apt, Suite, Unit</label>
            </th>
            <td class="setting-field">
                <input
                    type="text"
                    id="setting_{{ $group }}_street_2"
                    name="{{ $group }}_street_2"
                    data-autosave-key="{{ $group }}_street_2"
                    value="{{ $street2 }}"
                    placeholder="Suite 200"
                    class="regular-text autosave-setting"
                    autocomplete="address-line2">
            </td>
        </tr>

        {{-- City --}}
        <tr>
            <th scope="row">
                <label for="setting_{{ $group }}_city">City</label>
            </th>
            <td class="setting-field">
                <input
                    type="text"
                    id="setting_{{ $group }}_city"
                    name="{{ $group }}_city"
                    data-autosave-key="{{ $group }}_city"
                    value="{{ $city }}"
                    placeholder="New York"
                    class="regular-text autosave-setting"
                    autocomplete="address-level2">
            </td>
        </tr>

        {{-- State / Province --}}
        <tr>
            <th scope="row">
                <label for="setting_{{ $group }}_state">State / Province</label>
            </th>
            <td class="setting-field address-state-field {{ empty($states) ? 'state-text-mode' : 'state-select-mode' }}">

                <select
                    id="setting_{{ $group }}_state"
                    name="{{ $group }}_state"
                    data-autosave-key="{{ $group }}_state"
                    class="regular-text autosave-setting address-state-select"
                    autocomplete="address-level1"
                    data-searchable="true"
                    @if(empty($states)) style="display:none" @endif>

                    <option value="">-- Select state --</option>

                    @foreach($states as $code => $name)
                        <option value="{{ $code }}"
                            {{ $state === $code ? 'selected' : '' }}>
                            {{ $name }}
                        </option>
                    @endforeach

                </select>

                <input
                    type="text"
                    id="setting_{{ $group }}_state_text"
                    name="{{ $group }}_state_text"
                    data-autosave-key="{{ $group }}_state"
                    value="{{ !empty($states) ? '' : $state }}"
                    placeholder="State / Province / Region"
                    class="regular-text autosave-setting address-state-input"
                    autocomplete="address-level1"
                    @if(!empty($states)) style="display:none" @endif>

            </td>
        </tr>

        {{-- ZIP / Postal Code --}}
        <tr>
            <th scope="row">
                <label for="setting_{{ $group }}_zip">ZIP / Postal Code</label>
            </th>
            <td class="setting-field">
                <input
                    type="text"
                    id="setting_{{ $group }}_zip"
                    name="{{ $group }}_zip"
                    data-autosave-key="{{ $group }}_zip"
                    value="{{ $zip }}"
                    placeholder="10001"
                    data-format="postal"
                    class="regular-text autosave-setting"
                    autocomplete="postal-code">
            </td>
        </tr>

        {{-- Country --}}
        <tr>
            <th scope="row">
                <label for="setting_{{ $group }}_country">Country</label>
            </th>
            <td class="setting-field address-country-field">
                <select
                    id="setting_{{ $group }}_country"
                    name="{{ $group }}_country"
                    data-autosave-key="{{ $group }}_country"
                    class="regular-text autosave-setting address-country-select"
                    autocomplete="country"
                    data-searchable="true">

                    <option value="">-- Select country --</option>

                    @foreach($countries as $code => $name)
                        <option value="{{ $code }}"
                            {{ $country === $code ? 'selected' : '' }}>
                            {{ $name }}
                        </option>
                    @endforeach

                </select>
            </td>
        </tr>
    </table>
</div>
