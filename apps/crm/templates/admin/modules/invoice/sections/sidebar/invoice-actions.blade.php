<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/sidebar/invoice-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Actions panel, tiered:

    Tier 1 (primary)  Preview, Send/Resend, and Mark as Sent beside
                      Send while the invoice is unsent.
    Tier 2 (module)   The money-state-sensitive buttons (record payment,
                      refund, adjust, duplicate, credits, recurring). They
                      live in the #tssg-region-actions-dynamic inner region,
                      sourced from the invoice-actions-dynamic partial, which
                      is the only part of the panel AJAX-refreshed after a
                      money operation. The wrapper itself is the tier so the
                      classes survive the refresh.
    Tier 3 (global)   Save as Preset (embedded modal), Send Notifier
                      (init-based dropdown), Schedule Meeting (embedded
                      modal), Public Link, feedback strip. Stable across
                      money operations so their bindings survive.

    The Stripe notice leads the panel when online payments are unconfigured.

    The payment/refund/credit modals are rendered unconditionally for
    saved invoices as siblings of the panel, so they exist before the
    refreshed buttons that open them can appear.
--}}

<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    id="tssg-invoice-actions-panel"
    :data-attrs="[
        'invoice-id'      => $model->id,
        'ajax-action'     => 'tssg_invoice_send',
        'id-param'        => 'invoice_id',
        'model-id'        => $model->id,
        'module-label'    => 'Invoice',
        'recipient-name'  => $sendRecipient['name'],
        'recipient-email' => $sendRecipient['email'],
    ]">

    {{-- Stripe notice --}}
    @if(!$model->isDraft() && !$stripeConfigured)
        <div class="tssg-stripe-notice">
            <span class="dashicons dashicons-info-outline"></span>
            <span>Online payments require Stripe. Add your API keys in
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-settings&tab=integrations') . '#tssg-stripe-section') !!}">Settings</a>
                to enable the Pay Invoice button on the public page.</span>
        </div>
    @endif

    {{-- Primary --}}
    <div class="tssg-action-tier tssg-action-tier-primary">

        {{-- Preview --}}
        <button type="button"
                class="tssg-send-btn tssg-btn-primary"
                id="tssg-invoice-preview-btn">
            <span class="dashicons dashicons-visibility"></span>
            Preview
        </button>

        {{-- Send / Resend. A metered plan's source never sends: it is
             a pure template, and every bill generates as a counted
             child. The recurring banner explains the missing button. --}}
        @if($model->canSend() && empty($meteredPlanSource))
            <button type="button"
                    class="tssg-send-btn tssg-doc-send-btn tssg-btn-primary"
                    id="tssg-invoice-send">
                <span class="dashicons dashicons-email-alt"></span>
                Send to Client
            </button>

            {{-- Mark as Sent: issued as dated, no email, for an invoice
                 the client already has (InvoiceService::markSent()).
                 doc-send.js asks the server for the confirm's sentence
                 as the button is pressed. --}}
            <button type="button"
                    class="tssg-send-btn tssg-doc-mark-sent-btn tssg-btn-secondary"
                    id="tssg-invoice-mark-sent">
                <span class="dashicons dashicons-yes"></span>
                Mark as Sent
            </button>
        @elseif($model->canResend())
            <button type="button"
                    class="tssg-send-btn tssg-doc-send-btn tssg-btn-primary"
                    id="tssg-invoice-send">
                <span class="dashicons dashicons-controls-repeat"></span>
                Resend
            </button>
        @endif

    </div>

    {{-- Module: money-state-sensitive actions (AJAX-refreshed in place) --}}
    <div class="tssg-refresh-region tssg-action-tier tssg-action-tier-module"
         id="tssg-region-actions-dynamic">
        @include('admin.modules.invoice.sections.sidebar.invoice-actions-dynamic')
    </div>

    {{-- Global --}}
    <div class="tssg-action-tier tssg-action-tier-global">

        {{-- Save as Preset (stable; component embeds its own modal) --}}
        @includeIf('admin.partials.save-as-preset-slot')

        {{-- Send Email: the email modal with the invoice named (MAIL.md, Part 11) --}}
        <x-tssg.record-send-email :record="$model" />

        {{-- Send Notifier (stable; init-based dropdown) --}}
        @if($model->id && $model->client_id && !empty($notifiers))
            <div class="tssg-send-wrap" id="tssg-invoice-notifier-wrap"
                 data-client-name="{{ $model->title ?? 'this client' }}"
                 data-invoice-id="{{ $model->id }}">
                <button type="button"
                        class="tssg-send-btn"
                        id="tssg-invoice-notifier-btn"
                        aria-haspopup="true"
                        aria-expanded="false">
                    <span class="dashicons dashicons-migrate"></span>
                    Send Notifier
                </button>

                <div class="tssg-send-dropdown" id="tssg-invoice-notifier-dropdown" hidden>
                    <div class="tssg-send-search-wrap">
                        <input type="text"
                               class="tssg-send-search"
                               id="tssg-invoice-notifier-search"
                               placeholder="Search notifiers..."
                               autocomplete="off">
                    </div>

                    <div class="tssg-send-list" id="tssg-invoice-notifier-list">
                        @foreach($notifiers as $notifier)
                            <button type="button"
                                    class="tssg-send-option tssg-invoice-notifier-option"
                                    data-notifier-id="{{ $notifier->id }}"
                                    data-notifier-type="{{ $notifier->type }}"
                                    data-notifier-title="{{ $notifier->title }}">
                                <span class="dashicons dashicons-{{ $notifier->type === 'email' ? 'email' : 'smartphone' }}"></span>
                                <span class="tssg-send-option-label">{{ $notifier->title }}</span>
                            </button>
                        @endforeach
                    </div>

                    <span class="tssg-send-empty" id="tssg-invoice-notifier-empty" style="display:none">
                        No matching notifiers
                    </span>
                </div>
            </div>
        @endif

        {{-- Schedule Meeting (stable; partial embeds the modal) --}}
        @if($model->id && $model->client_id)
            @include('admin.partials.schedule-meeting-button', [
                'clientId'     => $model->client_id,
                'prefillTitle' => $model->title ?? '',
            ])
        @endif

        {{-- Public link wrap. Always rendered; the partial hides itself when the
             URL is empty so doc-send.js can reveal it on first send instead of
             building HTML in JS. --}}
        @include('admin.partials.public-link', [
            'url' => $model->public_token ? $model->publicUrl() : null,
        ])

        @include('admin.partials.send-feedback')

    </div>

</x-tssg.sidebar-panel>

{{-- Modals (siblings of the panel, outside the refreshed region).
     Rendered unconditionally for saved invoices so they exist before
     the refreshed buttons that open them can appear. The credit
     modals follow the same availability flag as the buttons that
     open them; their files are absent from the free build. --}}
@if($model->id)
    @include('admin.partials.payment-modal')
    @include('admin.partials.refund-modal')
@endif

@if($model->id && $model->client_id && ($creditNotesAvailable ?? false))
    @includeIf('admin.modules.invoice.sections.modals.credit-note-modal')
    @includeIf('admin.modules.invoice.sections.modals.apply-credit-modal')
@endif

{{-- Apply Deposit ships in every build. Mounted for any saved invoice
     with a client that is not itself a deposit, so it exists before a
     refreshed Apply Deposit button can appear. --}}
@if($model->id && $model->client_id && !$model->isDeposit())
    @include('admin.modules.invoice.sections.modals.apply-deposit-modal')
@endif
