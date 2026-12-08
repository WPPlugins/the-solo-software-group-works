<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-default.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The top of Settings > Mail: where the business's emails leave from
    (MAIL.md, decision 53). While a mailbox is the default it is that
    mailbox: its address, whether Works reached it the last time it
    sent, Change and Disconnect. Change opens Mail setup at its
    Addresses step, where the mailbox connected or made becomes the
    default; Disconnect asks first (mailboxes.js). With no default it
    is the way into Mail setup, and says how emails leave meanwhile.

    The tab draws it and so does MailboxHandler's answer to every
    action on a mailbox, which mailboxes.js puts in this section's
    place, so which of the two it is is decided here alone.

    Variables:
      $automatic (array|null) Mailboxes::describe() of the default mailbox, null for none
      $setupUrl  (string)     Mail setup
      $changeUrl (string)     Mail setup's Addresses step
--}}

@if($automatic !== null)

    <x-tssg.section
        title="Sends from"
        id="tssg-mail-default"
        class="tssg-mail-default"
        data-mail-default
        data-mailbox="{{ $automatic['id'] }}"
        data-address="{{ $automatic['address'] }}">

        <div class="tssg-mail-sends">
            <p class="tssg-mail-sends-address">{{ $automatic['address'] }}</p>
            @if($automatic['error'] === '')
                <span class="tssg-status-pill" data-state="ok">
                    <span class="tssg-status-pill-dot"></span>
                    Active &middot; your default mailbox
                </span>
            @else
                <span class="tssg-status-pill" data-state="warning">
                    <span class="tssg-status-pill-dot"></span>
                    Not reached &middot; this website's own mailer sends for now
                </span>
                <span class="tssg-mail-words">{{ $automatic['error'] }}</span>
            @endif
            @if($automatic['made'])
                <span class="tssg-badge tssg-mailbox-made">Made by Works</span>
            @endif
        </div>

        <div class="tssg-btn-row">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($changeUrl) !!}">Change</a>
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mailbox-disconnect>Disconnect</button>
        </div>
        <p class="tssg-btn-row-hint">Change opens Mail setup. The mailbox you connect or make there becomes the default.</p>
    </x-tssg.section>

@else

    <x-tssg.section
        title="Send from your own mailbox"
        hint="Until one is set up, your emails go out through this website's own mailer."
        id="tssg-mail-default"
        class="tssg-mail-default"
        data-mail-default>

        <div class="tssg-btn-row">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($setupUrl) !!}">Set up Mail</a>
        </div>
        <p class="tssg-btn-row-hint">Finds where your email lives, then makes or connects a mailbox.</p>
    </x-tssg.section>

@endif
