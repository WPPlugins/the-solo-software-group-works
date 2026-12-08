<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-where.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 1, Where your email lives: nothing is asked. The body
    (partials.mail-setup-where-body) says where mail for the
    business's domain is delivered, read from DNS when the page was
    drawn. The card under it names the domain that was read and
    takes another: Check this domain posts tssg_mail_setup_locate,
    which keeps the domain and answers the body and the next step's
    guide afresh. The field is outside the body, so a redraw never
    takes it from under the person typing.

    Variables:
      $domain (string) the domain setup reads, '' where the site has none
      and those of partials.mail-setup-where-body
--}}

<div class="tssg-wizard-panel" data-mail-where>

    <h2 class="tssg-wizard-step-title">Where your email lives</h2>
    <p class="tssg-wizard-step-lead">
        Works looks up where email for your domain is delivered, so the next step can show how a mailbox is connected there.
    </p>

    <div data-mail-body="where">
        @include('admin.modules.mail.partials.mail-setup-where-body')
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">The domain Works read</h3>
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="tssg-mail-domain">Domain</label>
                    </th>
                    <td class="setting-field">
                        <input type="text"
                               id="tssg-mail-domain"
                               class="regular-text"
                               value="{{ $domain }}"
                               placeholder="yourbusiness.com"
                               autocomplete="off"
                               autocapitalize="none"
                               spellcheck="false"
                               aria-describedby="tssg-mail-domain-message"
                               data-mail-domain>
                        <p class="description">
                            What your email addresses end in. Change it where your email is on another domain than this website.
                        </p>
                        <p class="field-message field-message--error"
                           id="tssg-mail-domain-message"
                           role="alert"
                           data-mail-domain-message
                           hidden></p>
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-locate>Check this domain</button>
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
