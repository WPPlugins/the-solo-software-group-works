<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-mailbox.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The mailbox automatic mail leaves through, as Mail setup's
    Addresses step shows it once one is connected; nothing while
    there is none, when the step's form stands in its place. Drawn
    with the page and again by MailSetupHandler after a connect.

    A mailbox Works could not reach the last time it tried says so,
    with the server's own words under the sentence: mail goes by the
    site's mailer while it rests (Mailbox::isResting()), and
    connecting it again is the mend where its password changed.

    Variables:
      $mailbox    (?array) Mailboxes::describe(): id, address, server, status, error
      $oneMailbox (bool)   whether the site sends through one mailbox (no Mail feature), so another takes this one's place
--}}

@if($mailbox !== null)
    <div class="tssg-wizard-card tssg-mail-connected" data-mail-connected>
        <h3 class="tssg-wizard-card-title">{{ $mailbox['address'] }}</h3>

        <p class="tssg-mail-line">
            <span class="tssg-status-pill" data-state="{{ $mailbox['error'] !== '' ? 'warning' : 'ok' }}">
                <span class="tssg-status-pill-dot"></span>
                {{ $mailbox['error'] !== '' ? 'Not reached' : 'Connected' }}
            </span>
        </p>

        <p class="tssg-mail-line">Automatic mail leaves through this mailbox, by {{ $mailbox['server'] }}.</p>

        @if($mailbox['error'] !== '')
            <div class="tssg-notice tssg-notice-warning">
                <p>Works could not reach this mailbox the last time it tried, so mail goes by this website's own mailer for now. Connect it again if its password changed.</p>
                <p class="tssg-mail-words">{{ $mailbox['error'] }}</p>
            </div>
        @endif

        <p class="tssg-mail-line">
            <button type="button" class="tssg-link" data-mail-change>Connect a different mailbox</button>
        </p>
        @if($oneMailbox)
            <p class="description">A different mailbox takes this one's place.</p>
        @endif
    </div>
@endif
