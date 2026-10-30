<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-company.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<h2>Company Details</h2>
<p class="description">Used for quotes, invoices, and other communications</p>

<x-tssg.section
    title="Identity"
    hint="Company details appear on client-facing documents and pages, such as quotes, invoices, receipts, and the SMS consent page.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input
                name="settings[company_name]"
                label="Company Name"
                :value="$companySettings['company_name']"
                autosaveKey="company_name"
                description="Your business or personal name"
            />

            <x-tssg.setting-input
                name="settings[company_legal_name]"
                label="Legal Business Name"
                :value="$companySettings['company_legal_name']"
                autosaveKey="company_legal_name"
                description="Used on the authorization line of signed documents such as quotes. Falls back to your company name."
            />

            <x-tssg.setting-file-upload
                name="settings[company_logo_url]"
                label="Company Logo"
                :currentUrl="$companySettings['company_logo_url']"
                autosaveKey="company_logo_url"
                description="Shown on quotes, invoices, and emails. Crop to frame it."
                crop="free"
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section title="Contact">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input
                type="tel"
                name="settings[company_phone]"
                label="Phone Number"
                :value="$companySettings['company_phone']"
                autosaveKey="company_phone"
                placeholder="(555) 123-4567"
                data-format="phone"
                description="Shown to clients on documents, the default email footer, and the SMS consent page. Available as {company_phone} in messages."
            />

            <x-tssg.setting-input
                name="settings[company_ein_tin]"
                label="EIN/TIN"
                :value="$companySettings['company_ein_tin']"
                autosaveKey="company_ein_tin"
                placeholder="12-3456789"
                data-format="ein"
                description="Optional for tax purposes on invoices"
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section title="Mailing Address">
    <x-tssg.setting-address
        group="company"
        label=""
    />
</x-tssg.section>

<x-tssg.section
    title="Where You Operate"
    hint="Sets the country new clients and addresses start from, and the phone and postal formats used across the plugin.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-select
                name="settings[default_country]"
                label="Default Country"
                :options="$countries"
                :value="$companySettings['default_country']"
                autosaveKey="default_country"
                :searchable="true"
                description="Applied to new clients and addresses when none is given."
            />
        </tbody>
    </table>
</x-tssg.section>
