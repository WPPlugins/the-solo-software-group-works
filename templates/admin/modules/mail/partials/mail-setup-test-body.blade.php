<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-setup-test-body.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Test step's body: the address a test goes to and the press
    that sends it, or, while no mailbox is connected, what the step
    waits for and the way there. Drawn with the page and again by
    MailSetupHandler after a connect.

    The line under the field says how the last press went. It is
    drawn with the last test that went out through this mailbox, and
    mail-setup.js writes the next answer into it and into the error
    lines: a refusal is the sentence, with the server's own words
    under it.

    Variables:
      $mailbox (?array) Mailboxes::describe(), or null where none is connected
      $testTo  (string) the address the field starts with, the person's own
      $tested  (?array) to, on: the last test that went out through this mailbox
--}}

@if($mailbox === null)

    <div class="tssg-wizard-card">
        <p class="tssg-mail-line">Connect a mailbox first. A test leaves through it.</p>
        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-go="addresses">Open the Addresses step</button>
        </div>
    </div>

@else

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">Send a test email</h3>
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="tssg-mail-test-to">Send it to</label>
                    </th>
                    <td class="setting-field">
                        <input type="email"
                               id="tssg-mail-test-to"
                               class="regular-text"
                               value="{{ $testTo }}"
                               autocomplete="off"
                               autocapitalize="none"
                               spellcheck="false"
                               data-mail-test-to>
                        <p class="description">It leaves through {{ $mailbox['address'] }}, as your automatic emails will.</p>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="tssg-mail-sent" data-mail-test-sent @if($tested === null) hidden @endif>
            @if($tested !== null)
                A test went to {{ $tested['to'] }} on {{ $tested['on'] }}.
            @endif
        </p>
        <p class="field-message field-message--error tssg-mail-message"
           role="alert"
           data-mail-test-message
           hidden></p>
        <p class="tssg-mail-words" data-mail-test-words hidden></p>

        <div class="tssg-btn-row">
            <button type="button"
                    class="tssg-btn tssg-btn-secondary"
                    data-mail-test-go
                    data-mailbox="{{ $mailbox['id'] }}">
                Send test email
            </button>
        </div>
        <p class="tssg-btn-row-hint">It can take a minute to arrive. Look in the spam folder too.</p>
    </div>

@endif
