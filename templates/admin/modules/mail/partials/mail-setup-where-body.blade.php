<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-where-body.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The answer on Mail setup's first step (MailSetup::found(); MAIL.md,
    decision 61): who handles the domain's email, a line that says
    where it arrives, and Next step, what that means for the mailbox.
    The dot takes the answer's tone; the headline says it in words for
    a reader who does not see the dot. Drawn with the page and again by
    MailSetupHandler::locate() when the domain is looked up.

    Variables:
      $found (array) where, key, server, tone, title, line, next
--}}

<div class="tssg-mail-found" data-mail-found="{{ $found['where'] }}" data-tone="{{ $found['tone'] }}">
    <div class="tssg-mail-found-head">
        <span class="tssg-mail-found-dot" aria-hidden="true"></span>
        <div class="tssg-mail-found-words">
            <p class="tssg-mail-found-title">{{ $found['title'] }}</p>
            <p class="tssg-mail-found-line">{{ $found['line'] }}</p>
        </div>
    </div>

    @if($found['next'] !== '')
        <div class="tssg-mail-found-next">
            <p class="tssg-mail-found-next-label">Next step</p>
            <p class="tssg-mail-found-next-text">{{ $found['next'] }}</p>
        </div>
    @endif
</div>
