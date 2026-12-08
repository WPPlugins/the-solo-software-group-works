<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-where-body.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    What Mail setup's first step found: where mail for the domain is
    delivered, as a headline and the lines under it
    (MailSetup::found()). Drawn with the page and again by
    MailSetupHandler::locate() when another domain is checked.

    Variables:
      $found (array) where, key, server, title, lines
--}}

<div class="tssg-wizard-card tssg-mail-found" data-mail-found="{{ $found['where'] }}">
    <h3 class="tssg-wizard-card-title">{{ $found['title'] }}</h3>
    @foreach($found['lines'] as $line)
        <p class="tssg-mail-line">{{ $line }}</p>
    @endforeach
</div>
