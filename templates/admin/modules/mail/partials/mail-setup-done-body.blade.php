<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-done-body.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The last step's body, drawn with the page and again by
    MailSetupHandler each time the step is opened and on Finish, so
    it reads what the steps before it saved (MailSetup::summary()).

    One row an answer, with its state and the way back to the step
    that changes it. While no mailbox is connected a card says what
    Finish waits for. After Finish a card says where each thing is
    changed later.

    Variables:
      $isDone      (bool)   setup is finished
      $mailbox     (?array) the connected mailbox, or null
      $summary     (list)   key, label, value, state, step, action
      $madeAtHost  (string) MailSetup::madeAtHost(): the mailboxes Works made at the host, or ''
      $settingsUrl (string) Settings > Mail
--}}

{{-- Setup is finished only with a mailbox (MailSetup::isDone()), so
     the sentence that names it always has one to name. --}}
<h2 class="tssg-wizard-step-title">{{ $isDone ? 'Automatic email is set up.' : 'Finish' }}</h2>
<p class="tssg-wizard-step-lead">
    @if($isDone)
        Your emails leave through {{ $mailbox['address'] }} from here on.
    @else
        What automatic email starts with. Change anything here, then finish.
    @endif
</p>

<div class="tssg-wizard-card">
    <ul class="tssg-wizard-summary">
        @foreach($summary as $row)
            <li class="tssg-wizard-summary-row tssg-mail-answer {{ $row['state'] === 'done' ? 'is-complete' : 'is-skipped' }}">
                <span class="tssg-wizard-summary-state"></span>
                <span class="tssg-wizard-summary-label">
                    <span class="tssg-mail-answer-label">{{ $row['label'] }}</span>
                    <span class="tssg-mail-answer-value">{{ $row['value'] }}</span>
                </span>
                <button type="button" class="tssg-link tssg-mail-answer-go" data-mail-go="{{ $row['step'] }}">{{ $row['action'] }}</button>
            </li>
        @endforeach
    </ul>
</div>

@if($mailbox === null)

    <div class="tssg-wizard-card">
        <p class="tssg-mail-line">Automatic email needs a mailbox before it can finish. Until then your emails go by this website's own mailer, as they always have.</p>
        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-go="addresses">Open the Mailbox step</button>
        </div>
    </div>

@elseif($isDone)

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">Where it is changed later</h3>
        <ul class="tssg-wizard-start-links">
            <li>
                <a class="tssg-link" href="{!! esc_url($settingsUrl) !!}">Settings, Mail</a>
                <span class="description">The sender's name, where replies go, your mailboxes and how many emails leave in an hour.</span>
            </li>
        </ul>
        @if($madeAtHost !== '')
            <p class="description">{{ $madeAtHost }} What Works made is yours to manage there like any other mailbox, and Disconnect in Settings only makes Works forget a password.</p>
        @else
            <p class="description">Works made nothing at your host. The mailbox is yours to manage there, and Disconnect in Settings only makes Works forget its password.</p>
        @endif
    </div>

@endif
