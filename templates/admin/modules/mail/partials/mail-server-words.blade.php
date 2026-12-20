<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-server-words.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Why a mail server would not send or be read, as a mailbox shows it
    wherever its standing is drawn: the sentence a person reads first,
    then the server's own words, said to be the server's
    (Mailboxes::failureParts(); Grok's receipt of 3.1.1-rc.1). Nothing
    where the sentence is empty.

    Variables:
      $sentence (string) what went wrong, as a person reads it
      $words    (string) the server's own words, or ''
--}}

@if($sentence !== '')
    <span class="tssg-mail-failure">{{ $sentence }}</span>
    @if($words !== '')
        <span class="tssg-mail-words">The server said: {{ $words }}</span>
    @endif
@endif
