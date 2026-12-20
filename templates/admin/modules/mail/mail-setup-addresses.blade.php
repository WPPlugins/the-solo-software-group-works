<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-addresses.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 2, Mailbox: the one step setup needs. It connects the mailbox
    automatic email leaves through (MAIL.md, Part 5). The key stays
    addresses, as the code's word and the address's (decision 60).

    One card, Automatic emails send from (decision 190, the title of
    Settings > Mail's box), holds the mailbox as it stands
    (partials.mail-setup-mailbox, the box Settings > Mail draws too)
    or, with none, the ways to one (data-mail-ways). Where the mail is
    on this server and the host can make a mailbox (Premium), the
    ways are a choice (partials.mail-setup-create, paid): Let Works
    make it, recommended and chosen first, and Connect one you have
    (decision 65). Elsewhere, and in the free build, the connect form
    stands alone. mail-setup.js shows the form of the way chosen.

    Connect is the guided path: the guide to making a mailbox where
    the first step found the mail, then its address and its password,
    and Works finds the server. mail-setup.js asks
    tssg_mailbox_servers for the servers worth trying and signs in to
    each in turn (tssg_mailbox_connect), a request a server, with a
    line over the button naming the one being tried. It stops at a
    connection or a refused password. A server whose certificate is
    in another name is shown once all have been tried, for the person
    to confirm, and where nothing connects the server fields open with
    what was tried. Type the server yourself opens them at any time,
    and Connect then signs in to the server typed.

    With a mailbox connected the ways are put away behind Change
    mailbox, which brings them back with Keep and the address under
    them, the way back to the mailbox as it was; Next opens.

    Replies go to is core's reply_to setting, autosaved as on
    Settings > Mail, with the host's own addresses under it where
    Create is offered (partials.mail-setup-replies, paid).

    Variables:
      $suggested  (string) the address setup suggests, '' for none
      $replyTo    (string) the Reply-To setting
      $replyToNow (string) where a reply goes while that is empty, '' once it is set
                  or while a main mailbox takes the replies
      $mailReply  (array)  SettingsController::mailReply(): the line under the
                  field once a main mailbox is named, the team line, and `main`
      $create     (?array) what Create offers, null where it is not offered
      and those of partials.mail-setup-mailbox and partials.mail-guide
--}}

<div class="tssg-wizard-panel" data-mail-addresses>

    <h2 class="tssg-wizard-step-title">Mailbox</h2>
    <p class="tssg-wizard-step-lead">
        The mailbox Works sends your emails from: invoices, reminders and notices.
    </p>

    <div class="tssg-wizard-card tssg-mail-sends-card">
        <h3 class="tssg-wizard-card-title">Automatic emails send from</h3>

        <div data-mail-body="mailbox">
            @include('admin.modules.mail.partials.mail-setup-mailbox')
        </div>

        <div class="tssg-mail-ways" data-mail-ways @if($mailbox !== null) hidden @endif>

            <div data-mail-body="create">
                @if($create !== null)
                    @includeIf('admin.modules.mail.partials.mail-setup-create')
                @endif
            </div>

            {{-- Hidden while Let Works make it is the way chosen. --}}
            <div class="tssg-mail-connect" data-mail-connect @if($create !== null) hidden @endif>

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
                                <p class="description">Works keeps it encrypted, signs in with it and never shows it again.</p>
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

                <div class="tssg-btn-row tssg-btn-row--wide">
                    <button type="button" class="tssg-btn tssg-btn-primary" data-mail-connect-go>Connect</button>
                </div>
                <p class="tssg-btn-row-hint">
                    <button type="button" class="tssg-link" data-mail-server-toggle aria-expanded="false">Type the server yourself</button>
                </p>
            </div>

            {{-- While a connected mailbox is being changed: the way back
                 to it, named by mail-setup.js from the mailbox's box. --}}
            <p class="tssg-mail-keep" data-mail-keep hidden>
                <button type="button" class="tssg-link" data-mail-keep-go></button>
            </p>
        </div>
    </div>

    <div class="tssg-wizard-card tssg-mail-replies-card">
        <h3 class="tssg-wizard-card-title">Replies go to</h3>
        <p class="description">Where a client's reply to your emails lands: an inbox somebody reads.</p>

        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-input
                    type="email"
                    name="settings[email_reply_to]"
                    label="Reply-To address"
                    :value="$replyTo"
                    autosaveKey="email_reply_to"
                    placeholder="hello@yourbusiness.com"
                />
            </tbody>
        </table>
        @if($mailReply['main'])
            <p class="description">{{ $mailReply['replyTo'] }}</p>
        @elseif($replyToNow !== '')
            <p class="description" data-mail-reply-until>While this is empty, replies go to {{ $replyToNow }}.</p>
        @endif

        <div data-mail-body="replies">
            @if($create !== null)
                @includeIf('admin.modules.mail.partials.mail-setup-replies')
            @endif
        </div>

        <p class="description tssg-mail-sender-note">{{ $mailReply['team'] }}</p>
    </div>

    {{-- Both sentences ride on the hint, since another domain may
         bring Create or take it away (mail-setup.js). --}}
    <p class="tssg-mail-next-hint"
       data-mail-next-hint
       data-make="Make or connect a mailbox to go on."
       data-connect="Connect a mailbox to go on."
       @if($mailbox !== null) hidden @endif>{{ $create !== null ? 'Make or connect a mailbox to go on.' : 'Connect a mailbox to go on.' }}</p>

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
