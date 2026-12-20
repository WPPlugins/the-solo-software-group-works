<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-connections.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 5: connections as independent cards, every one
    optional. The Automatic email card hands over to Mail setup
    (MAIL.md, Part 20), opened with from=setup so its last step leads
    back here, at its Mailbox step once setup is finished; who email
    is from is set there and on Settings > Mail, and skipping both
    leaves sending as it was. Stripe, Twilio,
    and AI keys sit behind the shared wizard disclosures,
    collapsed by default.

    Twilio saves inline and reuses the Integrations tab's live
    status contract verbatim: twilio-status.js addresses the
    pill by id and the message span by class, verifies on load
    when all three credentials exist, and re-verifies after any
    twilio_* save.

    wizard.js shows the AI key row matching the provider
    selection.

    Each disclosure carries the shared x-tssg.setup-guide, so
    the walkthrough here and the one on the Integrations tab
    are the same copy from SetupGuides.

    Variables:
      $mailSetupUrl       (string) Mail setup, opened from here, at
                                   its Mailbox step once it is done
      $mailAddress        (string) the automatic mailbox's address,
                                   '' while none is connected
      $mailDone           (bool)   MailSetup::isDone()
      $stripeSettings     (array)
      $stripeWebhookUrl   (string)
      $twilioCompose      (bool)   the build carries texting and the license covers it
      $twilioSettings     (array)  sid / from phone; the auth token is
                                   read by x-tssg.setting-input itself
      $twilioSettingsUrl  (string)
      $aiCompose          (bool)
      $aiSovereign        (bool)
      $aiManagedPending   (bool)   disclosure not yet answered
      $aiKeysProvider     (string)
      $aiProviderOptions  (array)  slug => label
      $aiSettingsUrl      (string)
      $aiAppsCompose      (bool)    the build carries AI app connections
      $aiConnector        (array)   McpSettingsView::admin()
      $aiAppsUrl          (string)
      $proxyModeOptions   (array)   mode => label
      $proxyStatus        (array)   mode => tone / message
      $proxySettings      (array)   proxy_mode / proxy_trusted
      $proxyDetected      (bool)    whether the value below was
                                    filled in from this request
      $automaticSends     (array)   label / when / setting / checked,
                                    the installed apps' sends that go
                                    out on their own
      $notifiersUrl       (string)
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">{{ __('Connections', 'the-solo-software-group-works') }}</h2>
    <p class="tssg-wizard-step-lead">
        {{ __('Connect what you use today. Each of these can be changed later in Settings.', 'the-solo-software-group-works') }}
    </p>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Automatic email', 'the-solo-software-group-works') }}</h3>
        <p class="description">
            {{ __('Works sends some emails on its own: invoices, reminders, notices and links to your documents. Setting up automatic email gives them a mailbox on your own domain to leave through.', 'the-solo-software-group-works') }}
        </p>

        @if ($mailAddress !== '')
            <p class="description">
                {{ sprintf(__('Your emails leave through %s.', 'the-solo-software-group-works'), $mailAddress) }}
            </p>
        @else
            <p class="description">
                {{ __("Until one is connected, they go by this website's own mailer, as they always have.", 'the-solo-software-group-works') }}
            </p>
        @endif

        <div class="tssg-btn-row">
            <a class="tssg-btn tssg-btn-secondary" href="{!! esc_url($mailSetupUrl) !!}">
                {{ $mailDone ? __('Change mailbox', 'the-solo-software-group-works') : __('Set up automatic email', 'the-solo-software-group-works') }}
            </a>
        </div>
        <p class="tssg-btn-row-hint">{{ __('You come back to this step when you finish.', 'the-solo-software-group-works') }}</p>
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Stripe payments', 'the-solo-software-group-works') }}</h3>
        <p class="description">
            {{ __('Lets clients pay invoices and deposits by card from their public links.', 'the-solo-software-group-works') }}
        </p>

        <div class="tssg-wizard-disclosure">
            <button type="button"
                    class="tssg-wizard-disclosure-toggle"
                    data-wizard-disclosure
                    aria-expanded="false">
                {{ __('Add Stripe keys', 'the-solo-software-group-works') }}
            </button>

            <div class="tssg-wizard-disclosure-body">
                <table class="form-table" role="presentation">
                    <tbody>
                        <x-tssg.setting-input
                            name="settings[stripe_publishable_key]"
                            :label="__('Publishable Key', 'the-solo-software-group-works')"
                            :value="$stripeSettings['stripe_publishable_key']"
                            autosaveKey="stripe_publishable_key"
                            placeholder="pk_live_..."
                        />

                        <x-tssg.setting-input
                            type="password"
                            name="settings[stripe_secret_key]"
                            :label="__('Secret Key', 'the-solo-software-group-works')"
                            autosaveKey="stripe_secret_key"
                            placeholder="sk_live_..."
                        />

                        <x-tssg.setting-input
                            type="password"
                            name="settings[stripe_webhook_secret]"
                            :label="__('Webhook Signing Secret', 'the-solo-software-group-works')"
                            autosaveKey="stripe_webhook_secret"
                            placeholder="whsec_..."
                            :description="__('From the webhook endpoint you create in the Stripe dashboard.', 'the-solo-software-group-works')"
                        />

                        <tr>
                            <th scope="row">
                                <label for="tssg-wizard-stripe-webhook">{{ __('Webhook URL', 'the-solo-software-group-works') }}</label>
                            </th>
                            <td class="setting-field">
                                <div class="tssg-copy-row">
                                    <input type="text"
                                           readonly
                                           id="tssg-wizard-stripe-webhook"
                                           class="regular-text code"
                                           value="{!! esc_url($stripeWebhookUrl) !!}">
                                    <button type="button"
                                            class="tssg-btn-inline tssg-copy-btn"
                                            data-copy-target="tssg-wizard-stripe-webhook">
                                        {{ __('Copy', 'the-solo-software-group-works') }}
                                    </button>
                                </div>
                                <p class="description">
                                    {{ __('Add this endpoint in Stripe and paste its signing secret above.', 'the-solo-software-group-works') }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <x-tssg.setup-guide guide="stripe" />
            </div>
        </div>
    </div>

    @includeIf('admin.modules.wizard.wizard-connections-twilio')

    @includeIf('admin.modules.wizard.wizard-connections-ai')

    @includeIf('admin.modules.wizard.wizard-connections-ai-apps')

    {{-- The sends that reach a client with no send step: named here
         so nobody meets one by surprise. A send with a setting gets
         its switch; the rest switch off on their notifier. --}}
    @if(!empty($automaticSends))
        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title">{{ __('Automatic messages', 'the-solo-software-group-works') }}</h3>
            <p class="description">
                {{ __('These go to a client on their own, from the stock notifiers, so the work does not wait on a send button. Every notifier has a switch of its own under Notifiers; the ones below also have a switch here.', 'the-solo-software-group-works') }}
            </p>

            <table class="form-table" role="presentation">
                <tbody>
                    @foreach($automaticSends as $send)
                        @if($send['setting'] !== '')
                            <x-tssg.setting-checkbox
                                :name="'settings[' . $send['setting'] . ']'"
                                :label="$send['label']"
                                :checked="$send['checked']"
                                :autosaveKey="$send['setting']"
                                :description="$send['when']"
                            />
                        @else
                            <tr>
                                <th scope="row">{{ $send['label'] }}</th>
                                <td>
                                    <p class="description">{{ $send['when'] }} {{ __('Its switch is on the notifier.', 'the-solo-software-group-works') }}</p>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>

            <p class="description">
                <a href="{!! esc_url($notifiersUrl) !!}">{{ __('Open Notifiers', 'the-solo-software-group-works') }}</a>
            </p>
        </div>
    @endif

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Visitor IP Source', 'the-solo-software-group-works') }}</h3>
        <p class="description">
            @if($proxyDetected)
                {{ __('We had a look at how this page reached us and filled this in. Change it if it looks wrong. Consent records and activity logs save the address a visit came from, and if a CDN or load balancer sits in front of this site, the address your server sees is that service rather than the visitor.', 'the-solo-software-group-works') }}
            @else
                {{ __('Consent records and activity logs save the address a visit came from. If a CDN or load balancer sits in front of this site, the address your server sees is that service rather than the visitor, so this tells the plugin where to look for the real one.', 'the-solo-software-group-works') }}
            @endif
        </p>

        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-segmented-toggle
                    setting-key="proxy_mode"
                    :label="__('What sits in front of this site', 'the-solo-software-group-works')"
                    :options="$proxyModeOptions"
                    :value="$proxySettings['proxy_mode']"
                />
            </tbody>

            @foreach($proxyModeOptions as $proxyMode => $proxyLabel)
                <tbody data-reveal-key="proxy_mode"
                       data-reveal-value="{{ $proxyMode }}"
                       @if($proxySettings['proxy_mode'] !== $proxyMode) style="display:none" @endif>
                    <tr>
                        <td colspan="2">
                            <div class="tssg-notice tssg-notice-{{ $proxyStatus[$proxyMode]['tone'] }}">
                                {{ $proxyStatus[$proxyMode]['message'] }}
                            </div>
                        </td>
                    </tr>

                    @if($proxyMode === 'forwarded')
                        <x-tssg.setting-textarea
                            name="settings[proxy_trusted]"
                            :label="__('Proxy Addresses', 'the-solo-software-group-works')"
                            :value="$proxySettings['proxy_trusted']"
                            autosaveKey="proxy_trusted"
                            :rows="3"
                            :description="__('Your host supplies these. One address or range per line. Until a visit arrives from one of them, the plugin ignores what the proxy claims, because anyone can claim to be a visitor.', 'the-solo-software-group-works')"
                        />
                    @endif
                </tbody>
            @endforeach
        </table>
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
