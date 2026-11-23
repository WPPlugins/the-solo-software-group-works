<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/proposal-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Client-facing proposal page. All formatted strings,
    computed flags, and the rendered document HTML come from
    ProposalViewController. JS config flows through
    window.tssgPageConfig. The accept and reject forms open
    with $nonceField, the hidden nonce input the controller
    builds against the proposal's public token.
--}}

@extends('public.layouts.public')

@section('title', $title)

@section('content')

<div class="pv-wrapper">

    {{-- Status bar --}}
    <div class="pv-status-bar">
        <span>{{ $typeLabel }} from {{ $companyName }}</span>
        @if($isBeingUpdated)
            <span class="pv-status-badge is-updating">Being updated</span>
        @elseif($proposal->isExpired())
            <span class="pv-status-badge is-expired">Expired</span>
        @elseif($proposal->status === 'accepted')
            <span class="pv-status-badge">Accepted</span>
        @elseif($proposal->status === 'rejected')
            <span class="pv-status-badge">Declined</span>
        @elseif($expiryShort !== '')
            <span class="pv-status-badge">Valid until {{ $expiryShort }}</span>
        @endif
    </div>

    {{-- Document (populated by proposal-view.js from window.tssgPageConfig.documentHtml) --}}
    <div class="pv-document" id="pv-document"></div>

    {{-- Attached files --}}
    @include('public.proposal.sections.proposal-files')

    {{-- Error message --}}
    @if(!empty($error))
        <div class="pv-error">{{ $error }}</div>
    @endif

    {{-- Accepted notice, with the pay link while a plan's setup fee is owing --}}
    @if($proposal->status === 'accepted')
        <div class="pv-locked-notice">
            This {{ $typeLabelLower }} was accepted on {{ $acceptedAtLong }}.
            @if($setupPayUrl !== '')
                <a href="{!! esc_url($setupPayUrl) !!}" class="pv-locked-notice-link">Pay setup fee</a>
            @endif
        </div>
    @endif

    {{-- Expired notice --}}
    @if($proposal->isExpired() && !$isAcceptedOrRejected && !$isBeingUpdated)
        <div class="pv-expired-notice">
            This {{ $typeLabelLower }} expired on {{ $expiryLong }}.
            Please contact us for an updated proposal.
        </div>
    @endif

    {{-- Being updated: edited after sending, waiting to go out again --}}
    @if($updatingNotice !== '')
        <div class="pv-revised-notice">{{ $updatingNotice }}</div>
    @endif

    {{-- Optional line items (quotes only, when actionable) --}}
    @if($proposal->canAccept() && !empty($optionalRows))
        <div class="pv-optionals" id="pv-optionals">
            <h3>Optional Items</h3>
            <p class="pv-optionals-hint">
                Select which optional items to include in your total.
            </p>

            @foreach($optionalRows as $row)
                <div class="pv-optional-item">
                    <input type="checkbox"
                           class="pv-optional-check"
                           data-item-id="{{ $row['id'] }}"
                           data-amount="{{ $row['amount'] }}"
                           data-taxable="{{ $row['taxable'] ? '1' : '0' }}"
                           {{ $row['clientSelected'] ? 'checked' : '' }}>
                    <div class="pv-optional-title">
                        {{ $row['title'] }}
                        @if($row['description'] !== '')
                            <div class="pv-optional-desc">{{ $row['description'] }}</div>
                        @endif
                    </div>
                    <span class="pv-optional-amount">{{ $row['amountFormatted'] }}</span>
                </div>
            @endforeach

            <div class="pv-optional-total">
                <span>Estimated Total</span>
                <span id="pv-live-total">{{ $totalFormatted }}</span>
            </div>
        </div>
    @endif

    {{-- Promo code (acceptable proposals only; never on a change order
         or a service plan, whose recurring billing prices at full rate) --}}
    @if($proposal->canAccept() && !($isAddendum ?? false) && !($isServicePlan ?? false))
        @includeIf('public.proposal.partials.proposal-promo')
    @endif

    {{-- Accept/Reject (quotes + custom, when actionable) --}}
    @if($proposal->requiresSignature() && $proposal->canAccept())
        <div class="pv-actions" id="pv-actions">
            <h3>Accept This {{ $typeLabel }}</h3>

            {{-- Money due at signing: a deposit, or a plan's setup fee --}}
            @if($acceptHint !== '')
                <div class="pv-deposit-hint">{{ $acceptHint }}</div>
            @endif

            <form method="POST" id="pv-accept-form">
                {{ $nonceField }}
                <input type="hidden" name="proposal_action" value="accept">
                @if(!empty($optionalRows))
                    {{-- Says the page offered optional items, so none ticked posts an empty choice --}}
                    <input type="hidden" name="has_optionals" value="1">
                @endif
                <div id="pv-selected-items-inputs"></div>

                {{-- Scrollable terms. Accept waits until the box is read
                     to its end, and not every browser lets a keyboard
                     into a scrolling box by itself, so the box is a stop
                     for Tab where the arrow keys scroll it. --}}
                @if(!empty($terms))
                    <label class="pv-sig-label" id="pv-terms-label">Terms &amp; Conditions</label>
                    <div class="pv-terms-scroll"
                         id="pv-terms-scroll"
                         role="region"
                         tabindex="0"
                         aria-labelledby="pv-terms-label">
                        {!! nl2br(esc_html($terms)) !!}
                    </div>
                    <p class="pv-terms-hint" id="pv-terms-hint">
                        Please scroll through the full terms before accepting.
                    </p>
                @endif

                {{-- Agreement text --}}
                <p class="pv-sig-agreement">
                    By typing my name below and accepting, I agree to the terms and
                    conditions of this {{ $typeLabelLower }} and consent to sign
                    electronically.
                </p>

                {{-- Signature --}}
                <div class="pv-sig-field">
                    <label class="pv-sig-label" for="pv-signature">Your Signature (type your full name)</label>
                    <input type="text"
                           class="pv-sig-input"
                           name="client_signature"
                           id="pv-signature"
                           placeholder="{{ $sigHint ?: 'Your Full Name' }}"
                           autocomplete="name"
                           data-client-name="{{ $sigMatch }}"
                           required>
                    <div class="pv-sig-warning" id="pv-sig-warning">
                        The name entered does not appear to match the client on this proposal.
                        If this is correct, you may proceed.
                    </div>
                    <p class="pv-sig-esign-hint">
                        Typing your name and accepting serves as your legal electronic signature.
                    </p>
                </div>

                {{-- SMS consent, bundled into the accept POST.

                     Deliberately below the signature and outside the
                     accepted terms. Consent cannot be a condition of
                     purchase, and putting this inside terms the client
                     has to accept in order to buy makes it exactly
                     that. The panel's own copy says the proposal can
                     be accepted with the box untouched. --}}
                @includeIf('public.partials.sms-consent-slot', ['bundled' => true])

                {{-- Buttons --}}
                <div class="tssg-btn-row">
                    <button type="submit"
                            class="pv-btn pv-btn-accept"
                            id="pv-accept-btn"
                            {{ !empty($terms) ? 'disabled' : '' }}>
                        {{ $acceptLabel }}
                    </button>
                    <button type="button"
                            class="pv-btn pv-btn-reject"
                            id="pv-show-reject"
                            aria-expanded="false"
                            aria-controls="pv-reject-form">
                        Decline
                    </button>
                </div>
            </form>

            {{-- Reject form (toggled by JS) --}}
            <div class="pv-reject-form" id="pv-reject-form">
                <form method="POST">
                    {{ $nonceField }}
                    <input type="hidden" name="proposal_action" value="reject">
                    <label class="pv-sig-label" for="pv-reject-reason">Reason for declining (optional)</label>
                    <textarea class="pv-reject-textarea"
                              id="pv-reject-reason"
                              name="reject_reason"
                              placeholder="Help us understand your decision..."></textarea>
                    <button type="submit" class="pv-btn pv-btn-confirm-reject">
                        Confirm Decline
                    </button>
                </form>
            </div>
        </div>

    {{-- A change order another one overtook: no Accept, and the reason --}}
    @elseif($proposal->requiresSignature() && $proposal->isOvertaken() && in_array($proposal->status, ['sent', 'viewed'], true))
        <div class="pv-actions" id="pv-actions">
            <p class="pv-deposit-hint">This change order was written before another one was accepted, so it can no longer be accepted. Ask for a new one.</p>
        </div>

    {{-- Estimate CTA --}}
    @elseif($proposal->type === 'estimate' && !$proposal->isExpired() && !$isBeingUpdated)
        <div class="pv-estimate-cta">
            <p>Interested in moving forward? Request a formal quote based on this estimate.</p>
            <a href="{!! esc_url($quoteRequestMailto) !!}" class="pv-btn pv-btn-request-quote">
                Request a Quote
            </a>
        </div>
    @endif

    {{-- Footer --}}
    <div class="pv-footer">
        {{ $companyName }}
    </div>

</div>

@endsection
