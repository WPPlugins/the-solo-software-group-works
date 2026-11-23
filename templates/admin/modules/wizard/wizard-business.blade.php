<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-business.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 3: the rest of the business identity. Company name was
    captured on Welcome; everything here shares its disclosure.
    Address rides the shared setting-address component with the
    zip lookup autofill; default country may carry a locale
    prefill wizard.js commits on Next. Legal details sit behind
    the shared wizard disclosure, collapsed by default.

    Variables:
      $companySettings (array) values plus country_prefill flag
      $countries       (array) code => name
      $currencies      (array) code => label
      $uploadHint      (string)
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">
        <span class="w-copy-self">{{ __('Your business', 'the-solo-software-group-works') }}</span>
        <span class="w-copy-other">{{ __('The business', 'the-solo-software-group-works') }}</span>
    </h2>
    <p class="tssg-wizard-step-lead">
        {{ __('Everything here appears on documents, public links, and client emails.', 'the-solo-software-group-works') }}
    </p>

    <div class="tssg-wizard-card">
        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-input
                    type="tel"
                    name="settings[company_phone]"
                    :label="__('Phone Number', 'the-solo-software-group-works')"
                    :value="$companySettings['company_phone']"
                    autosaveKey="company_phone"
                    data-format="phone"
                    placeholder="(555) 123-4567"
                    :description="__('Shown on documents and available as {company_phone} in messages.', 'the-solo-software-group-works')"
                />

                <x-tssg.setting-file-upload
                    name="settings[company_logo_url]"
                    :label="__('Company Logo', 'the-solo-software-group-works')"
                    :currentUrl="$companySettings['company_logo_url']"
                    autosaveKey="company_logo_url"
                    crop="free"
                    :description="__('Shown on quotes, invoices, and emails. Crop to frame it.', 'the-solo-software-group-works') . ' ' . $uploadHint"
                />
            </tbody>
        </table>
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Mailing Address', 'the-solo-software-group-works') }}</h3>
        <x-tssg.setting-address
            group="company"
            label=""
        />
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Where You Operate', 'the-solo-software-group-works') }}</h3>
        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-select
                    name="settings[default_country]"
                    :label="__('Default Country', 'the-solo-software-group-works')"
                    :options="$countries"
                    :value="$companySettings['default_country']"
                    autosaveKey="default_country"
                    :searchable="true"
                    data-prefill="{{ $companySettings['country_prefill'] ? '1' : '0' }}"
                />

                <x-tssg.setting-select
                    name="settings[default_currency]"
                    :label="__('Currency', 'the-solo-software-group-works')"
                    :options="array_combine(
                        array_keys($currencies),
                        array_map(fn($code, $name) => $code . ' - ' . $name, array_keys($currencies), $currencies)
                    )"
                    :value="$companySettings['default_currency']"
                    autosaveKey="default_currency"
                    :searchable="true"
                    :description="__('Used everywhere a client or document has no currency of its own.', 'the-solo-software-group-works')"
                />

                <x-tssg.setting-select
                    name="settings[number_format]"
                    :label="__('Number Format', 'the-solo-software-group-works')"
                    :options="$numberFormatOptions"
                    :value="$companySettings['number_format']"
                    autosaveKey="number_format"
                    :description="__('How amounts are grouped on documents and entry fields. Preset from your site language.', 'the-solo-software-group-works')"
                />

                <x-tssg.setting-select
                    name="settings[currency_position]"
                    :label="__('Symbol Position', 'the-solo-software-group-works')"
                    :options="$currencyPositionOptions"
                    :value="$companySettings['currency_position']"
                    autosaveKey="currency_position"
                    :description="__('Where the currency symbol sits.', 'the-solo-software-group-works')"
                />

                <x-tssg.setting-checkbox
                    name="settings[tax_enabled]"
                    :label="__('Include Tax', 'the-solo-software-group-works')"
                    :checked="$companySettings['tax_enabled']"
                    autosaveKey="tax_enabled"
                    data-reveal-target=".tssg-tax-rate-setting"
                    :description="__('Add tax fields to invoices and proposals.', 'the-solo-software-group-works')"
                />
            </tbody>

            <tbody class="tssg-tax-rate-setting"
                   @if(empty($companySettings['tax_enabled'])) style="display:none" @endif>
                <x-tssg.setting-amount-field
                    setting-key="tax_rate"
                    :label="__('Tax Rate', 'the-solo-software-group-works')"
                    :value="$companySettings['tax_rate']"
                    mode="percent"
                    :managed-at="$taxManagedAt"
                    :description="__('Default tax rate seeded onto new invoices and proposals (e.g. 8.25 for 8.25%).', 'the-solo-software-group-works')"
                />
            </tbody>
        </table>
    </div>

    <div class="tssg-wizard-card">
        <div class="tssg-wizard-disclosure">
            <button type="button"
                    class="tssg-wizard-disclosure-toggle"
                    data-wizard-disclosure
                    aria-expanded="false">
                {{ __('More business details', 'the-solo-software-group-works') }}
            </button>

            <div class="tssg-wizard-disclosure-body">
                <table class="form-table" role="presentation">
                    <tbody>
                        <x-tssg.setting-input
                            name="settings[company_legal_name]"
                            :label="__('Legal Business Name', 'the-solo-software-group-works')"
                            :value="$companySettings['company_legal_name']"
                            autosaveKey="company_legal_name"
                            :description="__('Used on the authorization line of signed documents. Falls back to your company name.', 'the-solo-software-group-works')"
                        />

                        <x-tssg.setting-input
                            name="settings[company_ein_tin]"
                            :label="__('EIN/TIN', 'the-solo-software-group-works')"
                            :value="$companySettings['company_ein_tin']"
                            autosaveKey="company_ein_tin"
                            data-format="ein"
                            placeholder="12-3456789"
                            :description="__('Optional for tax purposes on invoices.', 'the-solo-software-group-works')"
                        />
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                data-wizard-back>
            {{ __('Back', 'the-solo-software-group-works') }}
        </button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn-inline tssg-wizard-skip-step"
                data-wizard-skip>
            {{ __('Skip', 'the-solo-software-group-works') }}
        </button>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            {{ __('Next', 'the-solo-software-group-works') }}
        </button>
    </footer>

</div>
