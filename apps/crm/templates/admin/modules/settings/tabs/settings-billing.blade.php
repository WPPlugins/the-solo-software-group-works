<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-billing.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Conditional groups live in sibling <tbody> wrappers carrying
     the reveal wiring (data-reveal-target class targets for
     checkboxes, data-reveal-key/value for toggles), with initial
     visibility server-rendered so nothing flashes before
     setting-reveal.js runs. --}}

<h2>Billing</h2>
<p class="description">Currency, tax, deposit, refund, and overdue invoice defaults</p>

<x-tssg.section
    title="Client Billing"
    hint="Default billing settings for new clients and documents.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-checkbox
                name="settings[multi_currency_enabled]"
                label="Multi-Currency Invoicing"
                :checked="$billingSettings['multi_currency_enabled']"
                autosaveKey="multi_currency_enabled"
                description="Allow per-client and per-document currency overrides. Adds a currency selector to client, invoice, and proposal pages."
            />

            <x-tssg.setting-checkbox
                name="settings[tax_enabled]"
                label="Include Tax"
                :checked="$billingSettings['tax_enabled']"
                autosaveKey="tax_enabled"
                data-reveal-target=".tssg-tax-rate-setting"
                description="Add tax fields to invoices and proposals, plus a per-client tax-exemption override. On by default."
            />
        </tbody>

        <tbody class="tssg-tax-rate-setting"
               @if(empty($billingSettings['tax_enabled'])) style="display:none" @endif>
            {{-- While an app keeps named rates (Works Books), its
                 default rate writes this percentage: the field is
                 read-only and the app's label links to where it is
                 changed (TaxRates::managedAt()). --}}
            <x-tssg.setting-amount-field
                setting-key="tax_rate"
                label="Tax Rate"
                :value="$billingSettings['tax_rate']"
                mode="percent"
                :managed-at="$taxManagedAt"
                description="Default tax rate seeded onto new invoices and proposals (e.g. 8.25 for 8.25%)."
            />
        </tbody>

        <tbody>
            <x-tssg.setting-select
                name="settings[default_currency]"
                label="Default Currency"
                :options="array_combine(
                    array_keys($currencies),
                    array_map(fn($code, $name) => $code . ' - ' . $name, array_keys($currencies), $currencies)
                )"
                :value="$billingSettings['default_currency']"
                autosaveKey="default_currency"
                :searchable="true"
                description="Used everywhere a client or document has no currency of its own."
            />

            <x-tssg.setting-select
                name="settings[number_format]"
                label="Number Format"
                :options="$numberFormatOptions"
                :value="$billingSettings['number_format']"
                autosaveKey="number_format"
                description="How amounts are grouped on documents, emails, and entry fields. Seeded from your site language."
            />

            <x-tssg.setting-select
                name="settings[currency_position]"
                label="Symbol Position"
                :options="$currencyPositionOptions"
                :value="$billingSettings['currency_position']"
                autosaveKey="currency_position"
                description="Where the currency symbol sits. Seeded from your site language."
            />

            <x-tssg.setting-select
                name="settings[default_due_date_preset]"
                label="Default Due Date"
                :options="$dueDatePresetOptions"
                :value="$billingSettings['default_due_date_preset']"
                autosaveKey="default_due_date_preset"
                description="Due date seeded onto new invoices from their issue date."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="Deposits"
    hint="Default deposit terms seeded onto new quotes.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-segmented-toggle
                setting-key="deposit_default_type"
                label="Deposit Defaults"
                :options="[
                    'none'    => 'No defaults',
                    'percent' => 'Percentage (%)',
                    'flat'    => 'Flat ($)',
                ]"
                :value="$billingSettings['deposit_default_type']"
                description="New quotes start with this deposit. Presets and per-quote edits can override it."
            />
        </tbody>

        <tbody data-reveal-key="deposit_default_type"
               data-reveal-value="percent|flat"
               @if($billingSettings['deposit_default_type'] === 'none') style="display:none" @endif>
            <x-tssg.setting-amount-field
                setting-key="deposit_default_amount"
                label="Default Amount"
                :value="$billingSettings['deposit_default_amount']"
                :mode="$billingSettings['deposit_default_type'] === 'flat' ? 'flat' : 'percent'"
                percent-field="deposit_default_type"
                description="Deposit amount for new quotes, as a percentage of the total or a flat amount."
            />

            <x-tssg.setting-select
                name="settings[deposit_default_due]"
                label="Deposit Due"
                :options="[
                    'immediately' => 'Immediately on acceptance',
                    'net3'        => 'Net 3 (3 days)',
                    'net7'        => 'Net 7 (7 days)',
                    'net14'       => 'Net 14 (14 days)',
                ]"
                :value="$billingSettings['deposit_default_due']"
                autosaveKey="deposit_default_due"
                description="When the deposit is due after the client accepts."
            />
        </tbody>
    </table>
</x-tssg.section>

{{-- Recurring invoices are a paid module; only a build that
     carries them has a next invoice to carry a balance to. --}}
@if($recurringCarried)
<table class="form-table" role="presentation">
    <tbody>
        <x-tssg.setting-checkbox
            name="settings[carry_forward_enabled]"
            label="Enable Carry-Forward Balances"
            :checked="$billingSettings['carry_forward_enabled']"
            autosaveKey="carry_forward_enabled"
            description="When a recurring invoice goes unpaid, add its balance as a 'Previous Balance' line on the next generated invoice. The earlier invoice then reads Carried and the client pays once, on the new one"
        />
    </tbody>
</table>
@endif

<x-tssg.section
    title="Refunds"
    hint="Controls how clients can request refunds on paid invoices.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-checkbox
                name="settings[client_refund_enabled]"
                label="Enable Client Refund Requests"
                :checked="$billingSettings['client_refund_enabled']"
                autosaveKey="client_refund_enabled"
                data-reveal-target=".tssg-refund-config"
                description="Allow clients to request refunds from the public invoice page"
            />
        </tbody>

        <tbody class="tssg-refund-config"
               @if(empty($billingSettings['client_refund_enabled'])) style="display:none" @endif>
            <x-tssg.setting-input
                type="number"
                name="settings[refund_window_days]"
                label="Refund Window (Days)"
                :value="$billingSettings['refund_window_days']"
                autosaveKey="refund_window_days"
                class="small-text"
                step="1"
                min="1"
                max="365"
                description="Number of days after payment that clients can request a refund"
            />

            <x-tssg.setting-checkbox
                name="settings[allow_partial_refunds]"
                label="Allow Partial Refunds"
                :checked="$billingSettings['allow_partial_refunds']"
                autosaveKey="allow_partial_refunds"
                description="Let clients request a partial refund amount instead of the full payment"
            />

            <x-tssg.setting-checkbox
                name="settings[refund_auto_approve]"
                label="Auto-Approve Refunds"
                :checked="$billingSettings['refund_auto_approve']"
                autosaveKey="refund_auto_approve"
                description="Automatically approve client refund requests without admin review"
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="Overdue Invoices"
    hint="Escalating reminders and late fees for overdue invoices.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-checkbox
                name="settings[overdue_reminder_enabled]"
                label="Enable Overdue Reminders"
                :checked="$billingSettings['overdue_reminder_enabled']"
                autosaveKey="overdue_reminder_enabled"
                data-reveal-target=".tssg-overdue-config"
                description="Automatically send payment reminders to clients with overdue invoices"
            />
        </tbody>

        <tbody class="tssg-overdue-config"
               @if(empty($billingSettings['overdue_reminder_enabled'])) style="display:none" @endif>
            <x-tssg.setting-input
                type="text"
                name="settings[overdue_reminder_schedule]"
                label="Reminder Schedule"
                :value="$billingSettings['overdue_reminder_schedule']"
                autosaveKey="overdue_reminder_schedule"
                description="Days after due date to send each reminder, comma-separated (e.g., 1,7,14 sends reminders at 1, 7, and 14 days overdue)"
            />
        </tbody>

        <tbody>
            <x-tssg.setting-segmented-toggle
                setting-key="late_fee_type"
                label="Late Fees"
                :options="[
                    'none'       => 'No late fees',
                    'percentage' => 'Percent (%)',
                    'flat'       => 'Flat ($)',
                ]"
                :value="$billingSettings['late_fee_type']"
                description="Automatically add a late fee line item to overdue invoices."
            />
        </tbody>

        <tbody data-reveal-key="late_fee_type"
               data-reveal-value="percentage|flat"
               @if($billingSettings['late_fee_type'] === 'none') style="display:none" @endif>
            <x-tssg.setting-amount-field
                setting-key="late_fee_amount"
                label="Fee Amount"
                :value="$billingSettings['late_fee_amount']"
                :mode="$billingSettings['late_fee_type'] === 'flat' ? 'flat' : 'percent'"
                percent-field="late_fee_type"
                description="Late fee added to overdue invoices, as a percentage of the total or a flat amount."
            />

            <x-tssg.setting-input
                type="number"
                name="settings[late_fee_grace_days]"
                label="Grace Period (Days)"
                :value="$billingSettings['late_fee_grace_days']"
                autosaveKey="late_fee_grace_days"
                class="small-text"
                step="1"
                min="0"
                max="90"
                description="Days after due date before a late fee is applied"
            />

            <x-tssg.setting-checkbox
                name="settings[late_fee_recurring]"
                label="Recurring Monthly Fees"
                :checked="$billingSettings['late_fee_recurring']"
                autosaveKey="late_fee_recurring"
                description="Apply the late fee again every 30 days while the invoice remains unpaid"
            />

            <x-tssg.setting-input
                type="number"
                name="settings[late_fee_cap]"
                label="Maximum Late Fees"
                :value="$billingSettings['late_fee_cap']"
                autosaveKey="late_fee_cap"
                class="small-text"
                step="0.01"
                min="0"
                description="Maximum total late fees per invoice (leave blank for no cap)"
            />
        </tbody>
    </table>
</x-tssg.section>

{{-- Service Contracts is a paid-build partial; the free build strips it. --}}
@includeIf('admin.modules.settings.partials.settings-billing-services')
