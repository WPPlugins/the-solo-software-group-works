<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/mail-compose.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The email modal's sheet, drawn once by the admin layout and empty:
    mail-compose.js fills it with the email it is opened on, which
    MailComposeHandler answers as the modal opens. Docked, so at a desk
    it stands at the bottom right with no scrim and the page behind it
    stays in reach; on a phone it slides up as any sheet does.

    Variables from MailCompose.php:
      $sheetId()      the sheet's id
      $undoSeconds()  how long Undo has after Send
--}}

<x-tssg.sheet :id="$sheetId()"
              title="New email"
              :dock="true"
              class="tssg-mail-compose-sheet"
              data-mail-compose-sheet
              data-undo-seconds="{{ $undoSeconds() }}" />
