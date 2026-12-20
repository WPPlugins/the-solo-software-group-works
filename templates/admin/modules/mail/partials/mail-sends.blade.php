<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-sends.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The default mailbox as a value, not a field: its address, whether
    Works reached it the last time it sent, with why and the server's
    own words where it did not, and Made by Works where Works made it at
    the host. One box, drawn by the top of Settings > Mail
    (partials.mail-default) and by Mail setup's Mailbox step
    (partials.mail-setup-mailbox), so the two show the mailbox alike
    (MAIL.md, decision 63).

    Settings > Mail adds how reading the mailbox stands
    (partials.mail-reading, paid, so through @includeIf). Mail setup's
    step does not: Try again is the tab's own script's.

    Variables:
      $mailbox (array) Mailboxes::describe(): address, made, error, error_words
      $reading (bool)  whether to say how reading stands. Optional
--}}

<div class="tssg-mail-sends">
    <p class="tssg-mail-sends-address">{{ $mailbox['address'] }}</p>
    @if($mailbox['error'] === '')
        <span class="tssg-status-pill" data-state="ok">
            <span class="tssg-status-pill-dot"></span>
            Active &middot; your default mailbox
        </span>
    @else
        <span class="tssg-status-pill" data-state="warning">
            <span class="tssg-status-pill-dot"></span>
            Not reached &middot; this website's own mailer sends for now
        </span>
        @include('admin.modules.mail.partials.mail-server-words', ['sentence' => $mailbox['error'], 'words' => $mailbox['error_words']])
    @endif
    @if($mailbox['made'])
        <span class="tssg-badge tssg-mailbox-made">Made by Works</span>
    @endif
    @if($reading ?? false)
        @includeIf('admin.modules.mail.partials.mail-reading', ['mailbox' => $mailbox])
    @endif
</div>
