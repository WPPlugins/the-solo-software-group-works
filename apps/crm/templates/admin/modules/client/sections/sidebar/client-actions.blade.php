<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/sections/sidebar/client-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    id="tssg-client-send-wrap"
    :data-attrs="[
        'email-verified' => $model->recipientEmailVerified() ? '1' : '0',
        'email-bounced'  => $model->recipientEmailBounce(),
        'sms-tier'       => $model->recipientSmsConsentTier(),
        'has-email'      => $model->recipientEmail() !== null ? '1' : '0',
        'has-phone'      => $model->recipientPhone() !== null ? '1' : '0',
        'client-name'    => $model->title ?? 'this client',
    ]">

    {{-- Global actions --}}
    <div class="tssg-action-tier tssg-action-tier-global">

        {{-- Send Email and Send Text (core's MAIL.md, decision 209):
             each one channel's menu, of what can be sent on it. A
             notifier picked opens the send on that channel's step,
             filled in, to be read before it goes. Under each button
             stands the line that says why it is closed, or what to
             know before sending: client.js shows the one that holds,
             from the client's state, which a save on the page
             changes. Every line is a div's worth of block so two
             never run together. --}}
        <div class="tssg-send-group" id="tssg-client-email-group">
            @if(!empty($emailNotifiers) && $sendMenus['notifiers'])
                <div class="tssg-send-wrap" id="tssg-client-email-wrap">
                    <button type="button"
                            class="tssg-send-btn"
                            id="tssg-client-email-btn"
                            aria-haspopup="true"
                            aria-expanded="false">
                        <span class="dashicons dashicons-email" aria-hidden="true"></span>
                        Send Email
                    </button>

                    <div class="tssg-send-dropdown" id="tssg-client-email-dropdown" hidden>
                        @if(count($emailNotifiers) > 6)
                            <div class="tssg-send-search-wrap">
                                <input type="text"
                                       class="tssg-send-search"
                                       id="tssg-client-email-search"
                                       placeholder="Search email notifiers..."
                                       aria-label="Search email notifiers"
                                       autocomplete="off">
                            </div>
                        @endif

                        <div class="tssg-send-list" id="tssg-client-email-list">
                            @if($sendMenus['write'])
                                <button type="button"
                                        class="tssg-send-option tssg-send-write"
                                        data-send-closes
                                        data-crm-mail-model="{{ $sendMenus['write']['model'] }}"
                                        data-crm-mail-id="{{ $sendMenus['write']['id'] }}">
                                    <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                                    <span class="tssg-send-option-label">Write a new email</span>
                                </button>
                            @endif

                            @foreach($emailNotifiers as $notifier)
                                <button type="button"
                                        class="tssg-send-option"
                                        data-notifier-id="{{ $notifier->id }}"
                                        data-notifier-type="email"
                                        data-notifier-title="{{ $notifier->title }}">
                                    <span class="dashicons dashicons-email" aria-hidden="true"></span>
                                    <span class="tssg-send-option-label">{{ $notifier->title }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            @elseif($sendMenus['write'])
                {{-- Nothing to list beside Write a new email, so the
                     button writes one at once: no menu of one row. --}}
                <button type="button"
                        class="tssg-send-btn"
                        id="tssg-client-email-btn"
                        data-crm-mail-model="{{ $sendMenus['write']['model'] }}"
                        data-crm-mail-id="{{ $sendMenus['write']['id'] }}">
                    <span class="dashicons dashicons-email" aria-hidden="true"></span>
                    Send Email
                </button>
            @else
                <button type="button" class="tssg-send-btn" id="tssg-client-email-btn" disabled>
                    <span class="dashicons dashicons-email" aria-hidden="true"></span>
                    Send Email
                </button>
                <div class="tssg-send-why" data-send-why="email-empty">No email notifiers yet.</div>
            @endif

            <div class="tssg-send-why" data-send-why="email-none" hidden><span data-send-name>{{ $model->title ?? 'This client' }}</span> has no email address yet.</div>
            <div class="tssg-send-why" data-send-why="email-bounced" hidden></div>
            <div class="tssg-send-why" data-send-why="email-unverified" hidden><span data-send-name>{{ $model->title ?? 'This client' }}</span>'s email address is unverified, so delivery is not confirmed.</div>
        </div>

        @if($sendMenus['texting'])
            <div class="tssg-send-group"
                 id="tssg-client-text-group"
                 data-texting-connected="{{ $sendMenus['connected'] ? '1' : '0' }}">
                <div class="tssg-send-wrap" id="tssg-client-text-wrap">
                    <button type="button"
                            class="tssg-send-btn"
                            id="tssg-client-text-btn"
                            aria-haspopup="true"
                            aria-expanded="false"
                            @if(empty($textNotifiers) || !$sendMenus['notifiers'] || !$sendMenus['connected']) disabled @endif>
                        <span class="dashicons dashicons-smartphone" aria-hidden="true"></span>
                        Send Text
                    </button>

                    @if(!empty($textNotifiers) && $sendMenus['notifiers'])
                        <div class="tssg-send-dropdown" id="tssg-client-text-dropdown" hidden>
                            @if(count($textNotifiers) > 6)
                                <div class="tssg-send-search-wrap">
                                    <input type="text"
                                           class="tssg-send-search"
                                           id="tssg-client-text-search"
                                           placeholder="Search text notifiers..."
                                           aria-label="Search text notifiers"
                                           autocomplete="off">
                                </div>
                            @endif

                            <div class="tssg-send-list" id="tssg-client-text-list">
                                @foreach($textNotifiers as $notifier)
                                    <button type="button"
                                            class="tssg-send-option"
                                            data-notifier-id="{{ $notifier->id }}"
                                            data-notifier-type="mms"
                                            data-notifier-tier="{{ $notifierTiers[$notifier->id] ?? 'written' }}"
                                            data-notifier-title="{{ $notifier->title }}">
                                        <span class="dashicons dashicons-smartphone" aria-hidden="true"></span>
                                        <span class="tssg-send-option-label">{{ $notifier->title }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                @if(!$sendMenus['connected'])
                    <div class="tssg-send-why" data-send-why="text-off">
                        @if($sendMenus['twilio'] !== '')
                            <a href="{!! esc_url($sendMenus['twilio']) !!}">Connect Twilio</a> in Settings to send texts.
                        @else
                            Texting isn't set up yet. A Works Admin connects it.
                        @endif
                    </div>
                @elseif(empty($textNotifiers) || !$sendMenus['notifiers'])
                    <div class="tssg-send-why" data-send-why="text-empty">No text notifiers yet.</div>
                @endif

                <div class="tssg-send-why" data-send-why="text-nophone" hidden><span data-send-name>{{ $model->title ?? 'This client' }}</span> has no phone number yet.</div>
                <div class="tssg-send-why" data-send-why="text-noconsent" hidden><span data-send-name>{{ $model->title ?? 'This client' }}</span> has not consented to text messages.</div>
                <div class="tssg-send-why" data-send-why="text-service" hidden><span data-send-name>{{ $model->title ?? 'This client' }}</span> has consented to service texts only. Promotional notifiers need their written consent.</div>
            </div>
        @endif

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
