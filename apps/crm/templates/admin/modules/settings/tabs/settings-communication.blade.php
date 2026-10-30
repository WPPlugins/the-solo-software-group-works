<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-communication.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Conditional groups live in sibling <tbody> wrappers carrying the
     reveal wiring, with initial visibility server-rendered so nothing
     flashes before setting-reveal.js runs. Surveys and Testimonials
     reveal their body on the enable checkbox; the promo template row
     nests a value reveal on its own <tr> so the checkbox toggle
     (tbody level) and the promo mode toggle (row level) stay
     independent. --}}

<h2>Client Communication</h2>
<p class="description">
    Email, messaging, and notification preferences
</p>

<x-tssg.section
    title="Email"
    id="tssg-settings-email"
    hint="Default sender identity, the shared footer, and automatic client emails.">

    <p class="description">
        Client email normally carries the sending user's name and reply
        address from My Profile. These cover everything else: scheduled
        sends, public links, and users who have not filled in a profile.
    </p>

    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input
                name="settings[email_from_name]"
                label="Default From Name"
                :value="$communicationSettings['email_from_name']"
                autosaveKey="email_from_name"
                description="Used on system email such as reminders and automatic notices. Falls back to your company name."
            />

            <x-tssg.setting-input
                type="email"
                name="settings[email_from_address]"
                label="From Address"
                :value="$communicationSettings['email_from_address']"
                autosaveKey="email_from_address"
                description="Every client email sends from this address, whoever triggered it. Use one your mail server is allowed to send for. Also available as {company_email} in messages."
            />

            <x-tssg.setting-input
                type="email"
                name="settings[email_reply_to]"
                label="Default Reply-To"
                :value="$communicationSettings['email_reply_to']"
                autosaveKey="email_reply_to"
                description="Where replies land on system email. Falls back to the From Address."
            />

            <x-tssg.setting-textarea
                name="settings[email_footer_template]"
                label="Email Footer Template"
                :value="$communicationSettings['email_footer_template']"
                autosaveKey="email_footer_template"
                :rows="6"
                placeholder="Leave blank to use the default footer (company name, phone, postal address, privacy, and unsubscribe on marketing sends)"
                description="HTML allowed. Tags: {company_name}, {company_phone}, {company_address}, {company_email}, {privacy_link}, {unsubscribe_link}, {site_url}, {year}. An empty tag drops its whole segment, so no stray separators. Unsubscribe renders on marketing sends only, which is what keeps transactional mail out of the promotions bucket. Keep the postal address: marketing email is required to carry one."
            />

            <x-tssg.setting-input
                type="url"
                name="settings[privacy_policy_url]"
                label="Privacy Policy URL"
                :value="$communicationSettings['privacy_policy_url']"
                autosaveKey="privacy_policy_url"
                placeholder="Defaults to your-site.com/privacy-policy"
                description="Linked from the SMS consent page and every outbound email footer. Leave blank to use your-site.com/privacy-policy, where WordPress generates a starter policy via Tools > Privacy."
            />

            <x-tssg.setting-textarea
                name="settings[email_signoff_default]"
                label="Default Email Signoff"
                :value="$communicationSettings['email_signoff_default']"
                autosaveKey="email_signoff_default"
                :rows="3"
                placeholder="Best,&#10;{sender_name}"
                description="Used as {signoff} when the sending user has no personal signoff. Merge tags such as {sender_name} work here."
            />

            <x-tssg.setting-input-number
                name="settings[verify_token_expiry_hours]"
                label="Verification Link Expiry"
                :value="$communicationSettings['verify_token_expiry_hours'] ?? 48"
                :min="1"
                :max="168"
                :step="1"
                autosave-key="verify_token_expiry_hours"
                description="Hours until email verification links expire (default 48)"
            />

            <x-tssg.setting-checkbox
                name="settings[enable_auto_welcome]"
                label="Auto Welcome"
                :checked="$communicationSettings['enable_auto_welcome']"
                autosaveKey="enable_auto_welcome"
                description="Send welcome notifier when a new client is created"
            />

            <x-tssg.setting-segmented-toggle
                setting-key="consent_region_mode"
                label="Consent Region"
                :options="[
                    'us'          => 'US Opt-Out',
                    'gdpr_auto'   => 'GDPR Auto-Request',
                    'gdpr_manual' => 'GDPR Manual',
                ]"
                :value="$communicationSettings['consent_region_mode']"
                description="Governs email and text consent together. US Opt-Out starts new clients subscribed to email, with unsubscribe on every campaign (CAN-SPAM), and lets service-text consent rest on your business attestation. Both GDPR modes start clients unsubscribed and require every text consent to be given by the client themselves: Auto-Request puts an opt-in button in the welcome email, so it needs Auto Welcome on; Manual leaves invitations to you. Choose a GDPR mode for Canada as well: CASL penalties exceed the US ones and its implied consent expires. The manual Send opt-in action works in every mode."
            />

            <x-tssg.setting-checkbox
                name="settings[include_line_details_in_notifications]"
                label="Include Line Item Details"
                :checked="$communicationSettings['include_line_details_in_notifications'] ?? false"
                autosaveKey="include_line_details_in_notifications"
                description="Lets invoice and receipt notifications name line items in the body, on email and MMS alike. Off by default, leaving only the invoice number, total, and a link."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="Text Messages"
    id="tssg-text-messages"
    feature="sms"
    hint="Outbound MMS, the public consent page, and per-client opt-in requests.">
    @includeIf('admin.modules.settings.partials.settings-communication-sms')
</x-tssg.section>

{{-- Customer Surveys --}}
<x-tssg.section
    title="Customer Surveys"
    id="tssg-settings-surveys"
    feature="surveys"
    hint="Auto-trigger satisfaction surveys after invoice payment. Per-survey promo configuration lives on the survey edit page.">
    @includeIf('admin.modules.settings.partials.settings-communication-surveys')
</x-tssg.section>

{{-- Testimonials --}}
<x-tssg.section
    title="Testimonials"
    id="tssg-settings-testimonials"
    feature="testimonials"
    hint="Auto-trigger testimonial requests after invoice payment, optionally rewarding clients with a promo code on submission.">
    @includeIf('admin.modules.settings.partials.settings-communication-testimonials')
</x-tssg.section>


{{-- Notifier Maintenance --}}
<x-tssg.section
    title="Notifier Templates"
    id="tssg-notifier-maintenance"
    hint="Restore the notifiers that ship with the plugin to their original wording.">

    <p class="description">
        Edit individual notifiers under
        <a class="tssg-link" href="{!! esc_url($notifierListUrl) !!}">Notifiers</a>.
        Reverting restores the stock subject and body for every notifier
        that shipped with the plugin, in both email and text form.
        Notifiers you created yourself are left alone.
    </p>

    <div class="tssg-panel-action">
        <button type="button"
                class="tssg-btn tssg-btn-danger"
                id="tssg-revert-stock-notifiers">
            Revert all stock notifiers
        </button>
        <p class="description">This cannot be undone.</p>
    </div>

</x-tssg.section>
