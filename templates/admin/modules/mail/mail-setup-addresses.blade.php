<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-addresses.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 2, Addresses: the one step setup needs. It connects the
    mailbox automatic mail leaves through, by the guided path
    (MAIL.md, Part 5): the guide to making a mailbox where the first
    step found the mail, then its address and its password, and
    Works finds the server.

    Connect is mail-setup.js's. It asks tssg_mailbox_servers for the
    servers worth trying and signs in to each in turn
    (tssg_mailbox_connect), a request a server, with a line over the
    button naming the one being tried. It stops at a connection or a
    refused password. A server whose certificate is in another name is shown
    once all have been tried, for the person to confirm, and where
    nothing connects the server fields open with what was tried.
    Type the server yourself opens them at any time, and Connect
    then signs in to the server typed.

    Where the mail is on this server and the host can make a mailbox
    (Premium), Create stands over the form: the mailbox made in one
    press (partials.mail-setup-create, paid, its script mail-create.js),
    with the guide folded below as the way to make it by hand.

    The mailbox as it stands (partials.mail-setup-mailbox) is
    redrawn after a connect. With one connected the ways to one
    (data-mail-way) are put away behind Connect a different mailbox,
    and Next opens.

    Where replies go is core's reply_to setting, autosaved as on
    Settings > Mail, with the host's own addresses under it where
    Create is offered (partials.mail-setup-replies, paid).

    Variables:
      $suggested  (string) the address setup suggests, '' for none
      $replyTo    (string) the Reply-To setting
      $replyToNow (string) where a reply goes while that is empty, '' once it is set
      $create     (?array) what Create offers, null where it is not offered
      and those of partials.mail-setup-mailbox and partials.mail-guide
--}}

<div class="tssg-wizard-panel" data-mail-addresses>

    <h2 class="tssg-wizard-step-title">Addresses</h2>
    <p class="tssg-wizard-step-lead">
        The mailbox your automatic emails leave through: invoices, reminders and notices. One is enough to start.
    </p>

    <div data-mail-body="mailbox">
        @include('admin.modules.mail.partials.mail-setup-mailbox')
    </div>

    <div data-mail-body="create" data-mail-way @if($mailbox !== null) hidden @endif>
        @if($create !== null)
            @includeIf('admin.modules.mail.partials.mail-setup-create')
        @endif
    </div>

    <div class="tssg-wizard-card" data-mail-connect data-mail-way @if($mailbox !== null) hidden @endif>
        <h3 class="tssg-wizard-card-title">Connect a mailbox</h3>

        <div data-mail-body="guide">
            @include('admin.modules.mail.partials.mail-guide')
        </div>

        {{-- A provider's own steps for an address it gave out, put
             here by mail-setup.js when such an address is typed. --}}
        <div data-mail-address-guide hidden></div>

        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="tssg-mail-address">Email address</label>
                    </th>
                    <td class="setting-field">
                        {{-- The suggested address is Create's to make where it
                             is offered, so this form starts empty there. --}}
                        <input type="email"
                               id="tssg-mail-address"
                               class="regular-text"
                               value="{{ $create === null ? $suggested : '' }}"
                               placeholder="notifications@yourbusiness.com"
                               autocomplete="off"
                               autocapitalize="none"
                               spellcheck="false"
                               data-mail-address
                               data-suggested="{{ $create === null ? $suggested : '' }}">
                        <p class="description">The mailbox's own address, as it was made.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="tssg-mail-password">Password</label>
                    </th>
                    <td class="setting-field">
                        <input type="password"
                               id="tssg-mail-password"
                               class="regular-text"
                               autocomplete="new-password"
                               data-mail-password>
                        <p class="description">The mailbox's password. Works keeps it encrypted, signs in with it, and never shows it again.</p>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="tssg-mail-server" data-mail-server hidden>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="tssg-mail-host">Outgoing server</label>
                        </th>
                        <td class="setting-field">
                            <input type="text"
                                   id="tssg-mail-host"
                                   class="regular-text"
                                   placeholder="mail.yourbusiness.com"
                                   autocomplete="off"
                                   autocapitalize="none"
                                   spellcheck="false"
                                   data-mail-host>
                            <p class="description">Your host's email settings name it, as the outgoing or SMTP server.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="tssg-mail-port">Port</label>
                        </th>
                        <td class="setting-field">
                            <select id="tssg-mail-port" data-mail-port>
                                <option value="465">465 (SSL/TLS)</option>
                                <option value="587">587 (STARTTLS)</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="tssg-mail-username">Username</label>
                        </th>
                        <td class="setting-field">
                            <input type="text"
                                   id="tssg-mail-username"
                                   class="regular-text"
                                   autocomplete="off"
                                   autocapitalize="none"
                                   spellcheck="false"
                                   data-mail-username>
                            <p class="description">Only where it is not the email address.</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Which server is being tried, while the walk runs. --}}
        <p class="tssg-mail-trying" role="status" data-mail-connect-status hidden></p>

        <p class="field-message field-message--error tssg-mail-message"
           role="alert"
           data-mail-connect-message
           hidden></p>
        {{-- The server's own words under the sentence, and, where
             several servers were tried, a line for each. --}}
        <p class="tssg-mail-words" data-mail-connect-words hidden></p>
        <ul class="tssg-mail-tried" data-mail-connect-tried hidden></ul>

        @include('admin.modules.mail.partials.mail-setup-confirm')

        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-primary" data-mail-connect-go>Connect</button>
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-connect-cancel hidden>Cancel</button>
        </div>
        <p class="tssg-btn-row-hint">
            <button type="button" class="tssg-link" data-mail-server-toggle aria-expanded="false">Type the server yourself</button>
        </p>
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">Where replies go</h3>
        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-input
                    type="email"
                    name="settings[email_reply_to]"
                    label="Reply-To address"
                    :value="$replyTo"
                    autosaveKey="email_reply_to"
                    placeholder="hello@yourbusiness.com"
                    description="Where a client's reply to an automatic email goes: an inbox somebody reads. An email a person sends carries their own address from My Profile, where they have set one."
                />
            </tbody>
        </table>
        @if($replyToNow !== '')
            <p class="description" data-mail-reply-until>Until an address is typed here, replies go to {{ $replyToNow }}.</p>
        @endif
        <div data-mail-body="replies">
            @if($create !== null)
                @includeIf('admin.modules.mail.partials.mail-setup-replies')
            @endif
        </div>
    </div>

    <p class="tssg-mail-next-hint" data-mail-next-hint @if($mailbox !== null) hidden @endif>
        {{ $create !== null ? 'Make or connect a mailbox to go on.' : 'Connect a mailbox to go on.' }}
    </p>

    <footer class="tssg-wizard-footer">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next
                data-mail-next
                @if($mailbox === null) disabled @endif>
            Next
        </button>
    </footer>

</div>
