<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/sections/sidebar/client-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    id="tssg-client-send-wrap"
    :data-attrs="[
        'email-verified' => $model->recipientEmailVerified() ? '1' : '0',
        'sms-tier'       => $model->recipientSmsConsentTier(),
        'has-email'      => $model->recipientEmail() !== null ? '1' : '0',
        'has-phone'      => $model->recipientPhone() !== null ? '1' : '0',
        'client-name'    => $model->title ?? 'this client',
    ]">

    {{-- Global actions --}}
    <div class="tssg-action-tier tssg-action-tier-global">

        {{-- Send notifier --}}
        <div class="tssg-send-wrap">
            <button type="button"
                    class="tssg-send-btn"
                    id="tssg-client-send-btn"
                    aria-haspopup="true"
                    aria-expanded="false">
                <span class="dashicons dashicons-migrate"></span>
                Send Notifier
            </button>

            <div class="tssg-send-dropdown" id="tssg-client-send-dropdown" hidden>
                <div class="tssg-send-search-wrap">
                    <input type="text"
                           class="tssg-send-search"
                           id="tssg-send-search"
                           placeholder="Search notifiers..."
                           autocomplete="off">
                </div>

                <div class="tssg-send-list" id="tssg-send-list">
                    @if(!empty($notifiers))
                        @foreach($notifiers as $notifier)
                            <button type="button"
                                    class="tssg-send-option"
                                    data-notifier-id="{{ $notifier->id }}"
                                    data-notifier-type="{{ $notifier->type }}"
                                    data-notifier-tier="{{ $notifierTiers[$notifier->id] ?? 'written' }}"
                                    data-notifier-title="{{ $notifier->title }}">
                                <span class="dashicons dashicons-{{ $notifier->type === 'email' ? 'email' : 'smartphone' }}"></span>
                                <span class="tssg-send-option-label">{{ $notifier->title }}</span>
                            </button>
                        @endforeach
                    @endif
                </div>

                <div class="tssg-send-note tssg-send-empty" id="tssg-send-empty" style="display:none">
                    No notifiers available
                </div>

                {{-- One message per cause. The gating hides options
                     for three unrelated reasons and reporting the
                     wrong one sends somebody to check their Twilio
                     credentials when the answer is that the client
                     never consented to promotional texts.

                     They share tssg-send-note so several stack as
                     separate lines instead of running together, and
                     so the next one added inherits the styling
                     rather than rendering as raw body text.

                     Divs rather than spans on purpose: jQuery show()
                     restores a tag's default display, and for a span
                     that is inline, so two visible messages would run
                     into one another however the class is styled. --}}
                <div class="tssg-send-note tssg-send-gated-msg" id="tssg-send-gated-msg" style="display:none">
                    No notifiers can reach {{ $model->title ?? 'this client' }} yet.
                </div>

                {{-- A caution, not a gate: verification says the
                     address takes mail, and its absence says nothing
                     about consent, so the email options stay. --}}
                <div class="tssg-send-note tssg-send-gated-email" id="tssg-send-gated-email" style="display:none">
                    {{ $model->title ?? 'This client' }}'s email address is unverified, so delivery is not confirmed.
                </div>

                <div class="tssg-send-note tssg-send-gated-consent" id="tssg-send-gated-consent" style="display:none">
                    {{ $model->title ?? 'This client' }} has consented to service texts only.
                    Promotional notifiers need their written consent.
                </div>

                <div class="tssg-send-note tssg-send-gated-noconsent" id="tssg-send-gated-noconsent" style="display:none">
                    {{ $model->title ?? 'This client' }} has not consented to text messages.
                </div>

                <div class="tssg-send-note tssg-send-mms-hint" id="tssg-send-mms-hint" style="display:none">
                    Connect Twilio in Settings to send text notifiers.
                </div>
            </div>
        </div>

        {{-- Create proposal (navigates with client preselected).
             Behind the draft gate, so a client promoted on this page
             gets the button without a reload (model-save.js). --}}
        @if($model->id && !empty($proposalTypeOptions))
            <div class="tssg-send-wrap tssg-draft-gate" @if($model->isDraft()) hidden @endif>
                <button type="button"
                        class="tssg-send-btn"
                        id="tssg-create-proposal-btn"
                        aria-haspopup="true"
                        aria-expanded="false">
                    <span class="dashicons dashicons-media-document"></span>
                    Create Proposal
                </button>

                <div class="tssg-send-dropdown" id="tssg-create-proposal-dropdown" hidden>
                    <div class="tssg-send-list">
                        @foreach($proposalTypeOptions as $option)
                            @if(!empty($option['locked']))
                                @includeIf('admin.partials.send-option-locked', ['option' => $option])
                            @else
                                <a href="{!! esc_url($option['url']) !!}"
                                   class="tssg-send-option">
                                    <span class="dashicons dashicons-media-document"></span>
                                    <span class="tssg-send-option-label">{{ $option['label'] }}</span>
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        {{-- Schedule Meeting (partial includes the modal itself) --}}
        @if($model->id)
            @include('admin.partials.schedule-meeting-button', [
                'clientId' => $model->id,
            ])
        @endif

        {{-- Download vCard (client-import.js builds the export URL) --}}
        @if($model->id && !$model->isDraft())
            <button type="button"
                    class="tssg-send-btn"
                    data-vcard-client="{{ $model->id }}">
                <span class="dashicons dashicons-id"></span>
                Download vCard
            </button>
        @endif

        {{-- Fill empty draft fields from a contact file, or from the
             phone's contacts where the Contact Picker API exists
             (client-import.js reveals the button and posts a built
             vCard to the same single_parse path) --}}
        @if($model->id && $model->isDraft())
            <button type="button"
                    class="tssg-send-btn"
                    id="tssg-fill-from-file-btn">
                <span class="dashicons dashicons-upload"></span>
                Fill from File
            </button>

            <button type="button"
                    class="tssg-send-btn"
                    id="tssg-fill-contact-btn"
                    style="display:none">
                <span class="dashicons dashicons-smartphone"></span>
                Import from Contacts
            </button>

            <input type="file"
                   id="tssg-fill-from-file-input"
                   accept=".vcf,.csv,.xlsx,.ods"
                   style="display:none">

            <div class="tssg-send-feedback tssg-fill-feedback"
                 id="tssg-fill-feedback"
                 style="display:none">
                <span class="tssg-send-feedback-msg"></span>
            </div>

            {{-- Fixed duplicate banner: the actions panel sits below
                 the fold on mobile, so the identity-match warning
                 surfaces viewport-fixed; client-import.js fills it --}}
            <div class="tssg-fill-dup-banner"
                 id="tssg-fill-dup-banner"
                 style="display:none"
                 role="alert">
                <span class="tssg-fill-dup-banner-msg"
                      id="tssg-fill-dup-banner-msg"></span>
                <button type="button"
                        class="tssg-fill-dup-banner-close"
                        id="tssg-fill-dup-banner-close"
                        aria-label="Dismiss">
                    <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
                </button>
            </div>
        @endif

    </div>

</x-tssg.sidebar-panel>
