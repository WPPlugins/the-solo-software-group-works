<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/marketing-optin.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Public marketing opt-in confirmation page (GDPR).
    Three states driven by $state:
      confirm    -- user landed on the link, ask to confirm
      confirmed  -- success after POST
      invalid    -- token failed verification

    Variables:
      $state          string
      $companyName    auto-injected
      $clientLabel    display text for the client
      $submitUrl      POST target (same URL as GET)
      $nonceField     (only on 'confirm') hidden nonce input, bound to the token
      $missingConsent (only on 'confirm') user submitted without ticking box
      $expired        (only on 'confirm') the submitted form carried a stale
                      nonce; nothing was changed
--}}

@extends('public.layouts.public')

@section('title', $title)

@section('bodyClass', 'tssg-public tssg-public-document')

@section('content')
    <div class="tssg-unsub-page">
        <div class="tssg-unsub-card">

            @if($state === 'invalid')
                <h1 class="tssg-unsub-heading">Subscription Link Invalid</h1>
                <p class="tssg-unsub-body">
                    This subscription link is no longer valid. If you would
                    still like to subscribe, please contact
                    {{ $companyName ?: 'us' }} directly to receive a new link.
                </p>
            @endif

            @if($state === 'confirm')
                <h1 class="tssg-unsub-heading">Confirm Subscription</h1>

                @if(!empty($companyName))
                    <p class="tssg-unsub-company">{{ $companyName }}</p>
                @endif

                <p class="tssg-unsub-body">
                    Confirm that you would like to receive marketing emails
                    sent to <strong>{{ $clientLabel }}</strong>. You can
                    unsubscribe at any time using the link in any campaign
                    email.
                </p>

                @if(!empty($expired))
                    <p class="tssg-optin-error">
                        This page has expired. Reload it and try again.
                    </p>
                @endif

                <form method="POST" action="{!! esc_url($submitUrl) !!}" class="tssg-unsub-form">
                    {{ $nonceField }}
                    <input type="hidden" name="optin_action" value="confirm">

                    <label class="tssg-optin-consent">
                        <input type="checkbox"
                               name="marketing_consent"
                               value="1"
                               required>
                        I consent to receive marketing emails from
                        {{ $companyName ?: 'this business' }}.
                    </label>

                    @if(!empty($missingConsent))
                        <p class="tssg-optin-error">
                            Please check the consent box above to subscribe.
                        </p>
                    @endif

                    <button type="submit" class="tssg-unsub-btn tssg-unsub-btn-primary">
                        Confirm Subscription
                    </button>
                </form>
            @endif

            @if($state === 'confirmed')
                <h1 class="tssg-unsub-heading">You're Subscribed</h1>

                @if(!empty($companyName))
                    <p class="tssg-unsub-company">{{ $companyName }}</p>
                @endif

                <p class="tssg-unsub-body">
                    Thanks for subscribing. You'll start receiving marketing
                    emails
                    @if(!empty($companyName))
                        from <strong>{{ $companyName }}</strong>.
                    @else
                        soon.
                    @endif
                </p>

                <p class="tssg-unsub-body tssg-unsub-body-muted">
                    Changed your mind? You can unsubscribe via the link in any
                    campaign email.
                </p>

                {{-- Two consent asks on one page, accepted. Someone
                     who came here to subscribe is the most receptive
                     audience for the second, and the intent is the
                     same. Absent entirely when there is nothing left
                     to ask for. --}}
                @includeIf('public.partials.sms-consent-slot')
            @endif

        </div>
    </div>
@endsection
