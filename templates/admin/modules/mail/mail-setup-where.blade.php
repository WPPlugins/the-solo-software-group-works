<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-where.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 1, Domain: nothing is asked. One card names the domain setup
    reads and says who handles its email, and what that means for the
    next step (partials.mail-setup-where-body; MAIL.md, decision 61).
    Its title is the step's name, as on the rail (decision 60), and
    the lead under it says what the step does.

    The domain is drawn as text with Change, which opens the field in
    its place with Look up and Cancel (decision 62). The card's title
    names the field, so its label is for a screen reader. The field wears an
    @ in front of it, since a domain is what an address ends in after
    the @, and mail-setup.js drops an @ and whatever is before it as it
    is typed; the handler reads what follows the last @ too. Where no
    domain could be read the field stands open, with no Cancel.

    Look up posts tssg_mail_setup_locate, which keeps the domain and
    answers the answer and the next step's guide afresh. The answer is
    marked for a moment, and the line under it says it was looked up
    just now, and whether the answer is the one it was. The field is
    outside the answer's body, so a redraw never takes it from under
    the person typing.

    Variables:
      $domain   (string) the domain setup reads, '' where the site has none
      $lookedAt (string) when the page looked it up, as a time
      and those of partials.mail-setup-where-body
--}}

<div class="tssg-wizard-panel" data-mail-where>

    <h2 class="tssg-wizard-step-title">Domain</h2>
    <p class="tssg-wizard-step-lead">
        Works looks up who handles email for your domain. That decides how the next step sets up your mailbox.
    </p>

    <div class="tssg-wizard-card tssg-mail-domain-card">
        <h3 class="tssg-wizard-card-title">Your domain</h3>

        <div class="tssg-mail-domain-view" data-mail-domain-view @if($domain === '') hidden @endif>
            <span class="tssg-mail-domain-name" data-mail-domain-name>{{ $domain }}</span>
            <button type="button" class="tssg-link" data-mail-domain-change>Change</button>
        </div>

        <div class="tssg-mail-domain-edit" data-mail-domain-edit @if($domain !== '') hidden @endif>
            <label for="tssg-mail-domain" class="screen-reader-text">Domain</label>
            <div class="tssg-mail-at">
                <span class="tssg-mail-at-sign" aria-hidden="true">&#64;</span>
                <input type="text"
                       id="tssg-mail-domain"
                       class="regular-text"
                       value="{{ $domain }}"
                       placeholder="yourbusiness.com"
                       autocomplete="off"
                       autocapitalize="none"
                       spellcheck="false"
                       inputmode="url"
                       aria-describedby="tssg-mail-domain-hint tssg-mail-domain-message"
                       data-mail-domain>
            </div>
            <p class="description" id="tssg-mail-domain-hint">
                What your email addresses end in after the @, such as yourbusiness.com.
            </p>
            <p class="field-message field-message--error"
               id="tssg-mail-domain-message"
               role="alert"
               data-mail-domain-message
               hidden></p>
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-primary" data-mail-locate>Look up</button>
                <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-domain-cancel @if($domain === '') hidden @endif>Cancel</button>
            </div>
        </div>

        <div class="tssg-mail-answer-box" data-mail-answer>
            <div data-mail-body="where">
                @include('admin.modules.mail.partials.mail-setup-where-body')
            </div>
            <p class="tssg-mail-looked" role="status" data-mail-looked @if($domain === '') hidden @endif>Looked up at {{ $lookedAt }}.</p>
        </div>
    </div>

    <footer class="tssg-wizard-footer">
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            Next
        </button>
    </footer>

</div>
