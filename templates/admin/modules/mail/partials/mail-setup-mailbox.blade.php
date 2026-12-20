<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-mailbox.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The mailbox automatic email leaves through, as Mail setup's
    Mailbox step shows it once one is connected: the box Settings >
    Mail draws on its top (partials.mail-sends; MAIL.md, decision 63)
    and Change mailbox. Nothing while there is none, when the step's
    ways stand in its place. Drawn with the page and again by
    MailSetupHandler after a connect.

    A mailbox Works could not reach the last time it tried says so in
    the box, with the server's own words: mail goes by the site's
    mailer while it rests (Mailbox::isResting()), and connecting it
    again is the mend where its password changed.

    Change mailbox brings the ways back (mail-setup.js), with Keep and
    the address under them; the address rides on the root for that.

    Variables:
      $mailbox    (?array) Mailboxes::describe(): id, address, made, server, status, error, error_words
      $oneMailbox (bool)   whether the site sends through one mailbox (no Mail feature), so another takes this one's place
--}}

@if($mailbox !== null)
    <div class="tssg-mail-connected" data-mail-connected data-address="{{ $mailbox['address'] }}">
        @include('admin.modules.mail.partials.mail-sends', ['mailbox' => $mailbox])

        @if($mailbox['error'] !== '')
            <p class="tssg-mail-line">Connect it again if its password changed.</p>
        @endif

        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-change>Change mailbox</button>
        </div>
        @if($oneMailbox)
            <p class="tssg-btn-row-hint">A different mailbox takes this one's place.</p>
        @endif
    </div>
@endif
