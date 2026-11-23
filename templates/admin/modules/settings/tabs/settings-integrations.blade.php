<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-integrations.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Variables from SettingsController::render():
      $integrationSettings  (array)  the plain keys (publishable key, SID,
                                     from phone); each secret's field reads
                                     its own saved key (x-tssg.secret-input)
      $twilioFromPhoneHint  (string)
      $mmsSettingsUrl       (string)
      $stripeWebhookUrl     (string) endpoint to register in Stripe
--}}

<h2>Integrations</h2>
<p class="description">API keys and credentials for third-party services</p>

<x-tssg.section
    title="Stripe"
    hint="Payment processing. Clients pay invoices by card from the public invoice page.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input
                name="settings[stripe_publishable_key]"
                label="Publishable Key"
                :value="$integrationSettings['stripe_publishable_key']"
                autosaveKey="stripe_publishable_key"
                placeholder="pk_live_..."
            />

            <x-tssg.setting-input
                type="password"
                name="settings[stripe_secret_key]"
                label="Secret Key"
                autosaveKey="stripe_secret_key"
                placeholder="sk_live_..."
            />

            <x-tssg.setting-input
                type="password"
                name="settings[stripe_webhook_secret]"
                label="Webhook Secret"
                autosaveKey="stripe_webhook_secret"
                placeholder="whsec_..."
            />

            {{-- Endpoint the webhook secret belongs to. Stripe has no
                 way to discover it, so the address has to be copied
                 into their dashboard by hand. --}}
            <tr>
                <th scope="row">
                    <label for="tssg-stripe-webhook-url">Webhook URL</label>
                </th>
                <td class="setting-field">
                    <div class="tssg-copy-row">
                        <input type="text"
                               readonly
                               id="tssg-stripe-webhook-url"
                               class="regular-text code"
                               value="{!! esc_url($stripeWebhookUrl) !!}">
                        <button type="button"
                                class="tssg-btn-inline tssg-copy-btn"
                                data-copy-target="tssg-stripe-webhook-url">
                            Copy
                        </button>
                    </div>
                    <p class="description">
                        Add this endpoint in Stripe, then paste its signing
                        secret above. Payments are not recorded until both
                        are in place.
                    </p>
                </td>
            </tr>
        </tbody>
    </table>

    <x-tssg.setup-guide guide="stripe" />
</x-tssg.section>

<x-tssg.section
    title="Twilio"
    id="tssg-twilio-section"
    feature="sms"
    hint="SMS and MMS messaging. Powers client notifications, campaigns, and the SMS assistant.">
    @includeIf('admin.modules.settings.partials.settings-integrations-twilio')
</x-tssg.section>
