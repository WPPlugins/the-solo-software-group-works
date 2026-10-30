<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/unsubscribe.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Public unsubscribe + resubscribe page for marketing
    campaigns. Four states driven by $state:
      confirm       -- user landed on the link, ask to confirm
      unsubscribed  -- success after POST, offers resubscribe
      resubscribed  -- success after resubscribe POST
      invalid       -- token failed verification

    Variables:
      $state        string
      $companyName  auto-injected
      $clientLabel  display text for the client
      $submitUrl    POST target (same URL as GET)
      $nonceField   hidden nonce input, bound to the token
                    (confirm, unsubscribed, resubscribed)
      $expired      (confirm, unsubscribed) the submitted form
                    carried a stale nonce; nothing was changed
      $smsPromo     (unsubscribed only) promotional-text opt-out
                    state: visible, stopped, invite, button,
                    confirmation
--}}

@extends('public.layouts.public')

@section('title', $title)

@section('bodyClass', 'tssg-public tssg-public-document')

@section('content')
    <div class="tssg-unsub-page">
        <div class="tssg-unsub-card">

            @if($state === 'invalid')
                <h1 class="tssg-unsub-heading">Unsubscribe Link Invalid</h1>
                <p class="tssg-unsub-body">
                    This unsubscribe link is no longer valid. If you continue
                    to receive marketing emails you did not request, please
                    reach out to {{ $companyName ?: 'us' }} directly so we
                    can take care of it.
                </p>
            @endif

            @if($state === 'confirm')
                <h1 class="tssg-unsub-heading">Unsubscribe</h1>

                @if(!empty($companyName))
                    <p class="tssg-unsub-company">{{ $companyName }}</p>
                @endif

                <p class="tssg-unsub-body">
                    Confirm that you no longer want to receive marketing
                    emails sent to <strong>{{ $clientLabel }}</strong>.
                    Transactional emails (invoices, receipts, appointment
                    reminders) will continue regardless.
                </p>

                @if(!empty($expired))
                    <p class="tssg-optin-error">
                        This page has expired. Reload it and try again.
                    </p>
                @endif

                <form method="POST" action="{!! esc_url($submitUrl) !!}" class="tssg-unsub-form">
                    {{ $nonceField }}
                    <input type="hidden" name="unsub_action" value="confirm">
                    <button type="submit" class="tssg-unsub-btn tssg-unsub-btn-primary">
                        Confirm Unsubscribe
                    </button>
                </form>
            @endif

            @if($state === 'unsubscribed')
                <h1 class="tssg-unsub-heading">You're Unsubscribed</h1>

                @if(!empty($companyName))
                    <p class="tssg-unsub-company">{{ $companyName }}</p>
                @endif

                <p class="tssg-unsub-body">
                    You have been unsubscribed from marketing emails
                    @if(!empty($companyName))
                        from <strong>{{ $companyName }}</strong>.
                    @else
                        .
                    @endif
                    Transactional messages will still be sent when relevant.
                </p>

                <p class="tssg-unsub-body tssg-unsub-body-muted">
                    Changed your mind?
                </p>

                @if(!empty($expired))
                    <p class="tssg-optin-error">
                        This page has expired. Reload it and try again.
                    </p>
                @endif

                <form method="POST" action="{!! esc_url($submitUrl) !!}" class="tssg-unsub-form">
                    {{ $nonceField }}
                    <input type="hidden" name="unsub_action" value="resubscribe">
                    <button type="submit" class="tssg-unsub-btn tssg-unsub-btn-secondary">
                        Resubscribe
                    </button>
                </form>

                {{-- Promotional texts. A separate agreement from
                     marketing email, so stopping one leaves the
                     other running; below the rule because it is a
                     second decision, not a footnote to the first. --}}
                @if(!empty($smsPromo['stopped']))
                    <p class="tssg-unsub-sms tssg-unsub-sms-done">
                        {{ $smsPromo['confirmation'] }}
                    </p>
                @elseif(!empty($smsPromo['visible']))
                    <div class="tssg-unsub-sms">
                        <p class="tssg-unsub-body tssg-unsub-body-muted">
                            {{ $smsPromo['invite'] }}
                        </p>

                        <form method="POST" action="{!! esc_url($submitUrl) !!}" class="tssg-unsub-form">
                            {{ $nonceField }}
                            <input type="hidden" name="unsub_action" value="sms_stop">
                            <button type="submit" class="tssg-unsub-btn tssg-unsub-btn-secondary">
                                {{ $smsPromo['button'] }}
                            </button>
                        </form>
                    </div>
                @endif
            @endif

            @if($state === 'resubscribed')
                <h1 class="tssg-unsub-heading">Welcome Back</h1>

                @if(!empty($companyName))
                    <p class="tssg-unsub-company">{{ $companyName }}</p>
                @endif

                <p class="tssg-unsub-body">
                    You have been resubscribed and will receive marketing
                    emails again.
                </p>

                <p class="tssg-unsub-body tssg-unsub-body-muted">
                    Want to unsubscribe instead?
                </p>

                <form method="POST" action="{!! esc_url($submitUrl) !!}" class="tssg-unsub-form">
                    {{ $nonceField }}
                    <input type="hidden" name="unsub_action" value="confirm">
                    <button type="submit" class="tssg-unsub-btn tssg-unsub-btn-secondary">
                        Unsubscribe
                    </button>
                </form>
            @endif

        </div>
    </div>
@endsection
