<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-confirm.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The question a server whose certificate is in another name asks a
    Works Admin (MAIL.md, Part 17, The server's name), on the Addresses
    step: under the form that connects a mailbox, and under Create's
    card. The card's own script fills the sentence that names the
    server and the name, shows the notice and answers Yes, each within
    its own card.
--}}

<div class="tssg-notice tssg-notice-info tssg-mail-confirm" data-mail-confirm hidden>
    <p data-mail-confirm-text></p>
    <p>That is usual where a web host runs email for many domains on one server. If the name is your host's, confirm it, and Works holds the server to that name from here on.</p>
    <div class="tssg-btn-row">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-confirm-yes>Yes, connect</button>
    </div>
</div>
