<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-documents.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Document settings.

    General terms stay visible. Each type-specific terms block is a
    collapsed "+ Add X-specific terms" toggle (settings-terms.js) that
    opens to reveal the field plus a trash control; trashing clears the
    type terms and collapses back to the toggle, so the document falls
    back to general terms. A block auto-opens when its type already has
    content.

    Proposal defaults mirror the dropdowns on the proposal editor. The
    option lists come from AbstractProposal via SettingsController
    ($expiryDayOptions, $reminderDayOptions, $followupDayOptions) so the
    editor and these defaults never drift.
--}}

<h2>Document Settings</h2>
<p class="description">Default content for quotes, invoices, and other documents</p>

<x-tssg.section title="General">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-textarea
                name="settings[thank_you_note]"
                label="Thank You Note"
                :value="$documentSettings['thank_you_note']"
                autosaveKey="thank_you_note"
                :rows="3"
                description="Shown on proposals, invoices, and receipts."
            />

            <x-tssg.setting-textarea
                name="settings[terms_general]"
                label="General Terms & Conditions"
                :value="$documentSettings['terms_general']"
                autosaveKey="terms_general"
                :rows="8"
                description="The starting point for every document. Add type-specific terms below to override these per document type."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="Proposal"
    hint="Set terms for a specific proposal type to override the general terms. Leave a type empty to keep using the general terms.">

    <div class="tssg-terms-disclosure @if(trim((string)($documentSettings['terms_estimate'] ?? '')) !== '') is-open @endif">
        <a href="#" class="field-toggle-link tssg-terms-disclosure-toggle">
            <x-tssg.icon name="plus" />Add estimate-specific terms
        </a>
        <div class="tssg-terms-disclosure-body">
            <button type="button" class="tssg-terms-disclosure-remove"
                    aria-label="Remove estimate terms" title="Remove estimate terms">
                <span class="dashicons dashicons-trash"></span>
            </button>
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-textarea
                        name="settings[terms_estimate]"
                        label="Estimate Terms"
                        :value="$documentSettings['terms_estimate']"
                        autosaveKey="terms_estimate"
                        :rows="5"
                        description="Non-binding disclaimer shown on estimates. Falls back to General Terms if empty."
                    />
                </tbody>
            </table>
        </div>
    </div>

    <div class="tssg-terms-disclosure @if(trim((string)($documentSettings['terms_quote'] ?? '')) !== '') is-open @endif">
        <a href="#" class="field-toggle-link tssg-terms-disclosure-toggle">
            <x-tssg.icon name="plus" />Add quote-specific terms
        </a>
        <div class="tssg-terms-disclosure-body">
            <button type="button" class="tssg-terms-disclosure-remove"
                    aria-label="Remove quote terms" title="Remove quote terms">
                <span class="dashicons dashicons-trash"></span>
            </button>
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-textarea
                        name="settings[terms_quote]"
                        label="Quote Terms"
                        :value="$documentSettings['terms_quote']"
                        autosaveKey="terms_quote"
                        :rows="5"
                        description="Binding terms shown on quotes. Falls back to General Terms if empty."
                    />
                </tbody>
            </table>
        </div>
    </div>

    <div class="tssg-terms-disclosure @if(trim((string)($documentSettings['terms_custom'] ?? '')) !== '') is-open @endif">
        <a href="#" class="field-toggle-link tssg-terms-disclosure-toggle">
            <x-tssg.icon name="plus" />Add custom-proposal-specific terms
        </a>
        <div class="tssg-terms-disclosure-body">
            <button type="button" class="tssg-terms-disclosure-remove"
                    aria-label="Remove custom proposal terms" title="Remove custom proposal terms">
                <span class="dashicons dashicons-trash"></span>
            </button>
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-textarea
                        name="settings[terms_custom]"
                        label="Custom Proposal Terms"
                        :value="$documentSettings['terms_custom']"
                        autosaveKey="terms_custom"
                        :rows="5"
                        description="Terms shown on custom proposals. Falls back to General Terms if empty."
                    />
                </tbody>
            </table>
        </div>
    </div>

    {{-- Service plans are a paid module; their terms are offered
         only where the build carries them. --}}
    @if($servicePlansCarried)
    <div class="tssg-terms-disclosure @if(trim((string)($documentSettings['terms_service_plan'] ?? '')) !== '') is-open @endif">
        <a href="#" class="field-toggle-link tssg-terms-disclosure-toggle">
            <x-tssg.icon name="plus" />Add service-plan-specific terms
        </a>
        <div class="tssg-terms-disclosure-body">
            <button type="button" class="tssg-terms-disclosure-remove"
                    aria-label="Remove service plan terms" title="Remove service plan terms">
                <span class="dashicons dashicons-trash"></span>
            </button>
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-textarea
                        name="settings[terms_service_plan]"
                        label="Service Plan Terms"
                        :value="$documentSettings['terms_service_plan']"
                        autosaveKey="terms_service_plan"
                        :rows="5"
                        description="Terms shown on service agreements: cancellation notice, price adjustment, weather and skip policy, site access, auto-renew, and the recurring charge disclosure. Falls back to General Terms if empty."
                    />
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-select
                name="settings[default_expiry_days]"
                label="Default Expiration"
                :options="$expiryDayOptions"
                :value="$documentSettings['default_expiry_days']"
                autosaveKey="default_expiry_days"
                description="How long a new proposal stays valid before it expires."
            />

            {{-- The reminder and follow-up are scheduled sends the
                 background tasks run on their own; expiry itself is
                 a date on the document. --}}
            <x-tssg.setting-select
                name="settings[default_expiry_reminder_days]"
                label="Default Expiry Reminder"
                :options="$reminderDayOptions"
                :value="$documentSettings['default_expiry_reminder_days']"
                autosaveKey="default_expiry_reminder_days"
                description="When to remind the client before a proposal expires."
            />

            <x-tssg.setting-select
                name="settings[default_followup_days]"
                label="Default Follow-up"
                :options="$followupDayOptions"
                :value="$documentSettings['default_followup_days']"
                autosaveKey="default_followup_days"
                description="When to send a follow-up nudge after a proposal is sent."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section title="Invoice">
    <div class="tssg-terms-disclosure @if(trim((string)($documentSettings['terms_invoice'] ?? '')) !== '') is-open @endif">
        <a href="#" class="field-toggle-link tssg-terms-disclosure-toggle">
            <x-tssg.icon name="plus" />Add invoice-specific terms
        </a>
        <div class="tssg-terms-disclosure-body">
            <button type="button" class="tssg-terms-disclosure-remove"
                    aria-label="Remove invoice terms" title="Remove invoice terms">
                <span class="dashicons dashicons-trash"></span>
            </button>
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-textarea
                        name="settings[terms_invoice]"
                        label="Invoice Terms"
                        :value="$documentSettings['terms_invoice']"
                        autosaveKey="terms_invoice"
                        :rows="5"
                        description="Terms shown on invoices. Falls back to General Terms if empty."
                    />
                </tbody>
            </table>
        </div>
    </div>

    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-textarea
                name="settings[payment_instructions]"
                label="Payment Instructions"
                :value="$documentSettings['payment_instructions']"
                autosaveKey="payment_instructions"
                :rows="5"
                description="Shown to clients in the payment section of the public invoice page. Use it for check, bank transfer, or other offline payment details."
            />
        </tbody>
    </table>
</x-tssg.section>
