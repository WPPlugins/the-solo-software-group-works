<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-done.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 5, Done: nothing is asked. The body
    (partials.mail-setup-done-body) carries the step's title and
    lists what setup has, each row with the way back to its step;
    mail-setup.js redraws it each time the step is opened, since the
    steps before it save on their own. Finish is the press that
    marks setup done (tssg_mail_setup_finish), and it is refused,
    with the step to open, while no mailbox is connected.

    Both ways out of the footer are drawn and one is hidden, so
    Finish turns into the way back without a reload: to Settings >
    Mail, or to the install wizard where setup was opened from it.

    Variables:
      $isDone    (bool)   setup is finished
      $mailbox   (?array) the connected mailbox, or null
      $backLabel (string) Back to Settings, or Back to setup
      $backUrl   (string) where it leads
      and those of partials.mail-setup-done-body
--}}

<div class="tssg-wizard-panel" data-mail-done>

    <div data-mail-body="done">
        @include('admin.modules.mail.partials.mail-setup-done-body')
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-mail-finish
                @if($isDone) hidden @endif
                @if($mailbox === null) disabled @endif>
            Finish
        </button>
        <a class="tssg-btn tssg-btn-primary"
           href="{!! esc_url($backUrl) !!}"
           data-mail-finished
           @if(!$isDone) hidden @endif>
            {{ $backLabel }}
        </a>
    </footer>

</div>
