<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-default.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The top of Settings > Mail, the one box that covers automatic
    email (MAIL.md, decisions 53, 59 and 190): the mailbox invoices,
    proposals, reminders and notices leave from, and under it who
    they say they are from.

    While a mailbox is the default it is that mailbox
    (partials.mail-sends, the box Mail setup's Mailbox step draws too,
    here with how reading the mailbox stands), with Change mailbox and
    Disconnect, and Send a test email under them. Change mailbox opens
    automatic email's setup at its Mailbox step, where the mailbox
    connected or made becomes the default; Send a test email opens it
    at Test; Disconnect asks first (mailboxes.js). With no default it
    is the way into that setup, and says how emails leave meanwhile.

    The sender's fields follow, apart under a rule
    (#tssg-mail-sender, which the checkup's From row leads to), and
    autosave through the settings save. While a mailbox is the
    default, mail leaves from the mailbox's own address, so the From
    address goes under the Reply-To as the Backup From address: the
    address the website's own mailer sends from when the mailbox
    cannot be reached. With no default it is the From address, second,
    and every email is sent from it. Under either, a line says which
    address clients are given as the business's (decision 122). At the
    foot, a line says whose name a person's own email carries, and
    Automatic emails leads to the Notifiers list, where what each
    automatic email says is written (decision 152).

    The tab draws it and so does MailboxHandler's answer to every
    action on a mailbox, which mailboxes.js puts in this section's
    place, so which of the two it is, and where the From address
    stands, are decided here alone.

    Variables:
      $automatic (array|null) Mailboxes::describe() of the default mailbox, null for none
      $setupUrl  (string)     Mail setup
      $changeUrl (string)     Mail setup's Mailbox step
      $testUrl   (string)     Mail setup's Test step
      $sender    (array)      SettingsController::mailSender(): the three values,
                              covers (the box's own line), businessLine, reply
                              and automaticUrl
--}}

<x-tssg.section
    title="Automatic emails send from"
    :hint="$sender['covers'][$automatic !== null ? 'mailbox' : 'none']"
    id="tssg-mail-default"
    class="tssg-mail-default"
    data-mail-default
    :data-mailbox="$automatic['id'] ?? null"
    :data-address="$automatic['address'] ?? null">

    @if($automatic !== null)
        @include('admin.modules.mail.partials.mail-sends', ['mailbox' => $automatic, 'reading' => true])

        <div class="tssg-btn-row">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($changeUrl) !!}">Change mailbox</a>
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mailbox-disconnect>Disconnect</button>
        </div>
        <p class="tssg-btn-row-hint">Change mailbox opens automatic email setup. The mailbox you connect or make there becomes the default.</p>
        <p class="tssg-btn-row-hint">
            <a class="tssg-link" href="{!! esc_url($testUrl) !!}">Send a test email</a>
        </p>
    @else
        <div class="tssg-btn-row">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($setupUrl) !!}">Set up automatic email</a>
        </div>
        <p class="tssg-btn-row-hint">Finds who handles your email, then makes or connects a mailbox.</p>
    @endif

    <div class="tssg-mail-default-sender" id="tssg-mail-sender">
        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-input
                    name="settings[email_from_name]"
                    label="From name"
                    :value="$sender['name']"
                    autosaveKey="email_from_name"
                    description="Defaults to your company name."
                />

                @if($automatic === null)
                    <x-tssg.setting-input
                        type="email"
                        name="settings[email_from_address]"
                        label="From address"
                        :value="$sender['from']"
                        autosaveKey="email_from_address"
                        :description="'Every email is sent from this. Use an address on your own domain. ' . $sender['businessLine']"
                    />
                @endif

                <x-tssg.setting-input
                    type="email"
                    name="settings[email_reply_to]"
                    label="Reply-To address"
                    :value="$sender['replyTo']"
                    autosaveKey="email_reply_to"
                    :description="$sender['reply']['replyTo']"
                />

                @if($automatic !== null)
                    <x-tssg.setting-input
                        type="email"
                        name="settings[email_from_address]"
                        label="Backup From address"
                        :value="$sender['from']"
                        autosaveKey="email_from_address"
                        :description="'Sends from this if the mailbox cannot be reached. ' . $sender['businessLine']"
                    />
                @endif
            </tbody>
        </table>

        <p class="description tssg-mail-default-team">{{ $sender['reply']['team'] }}</p>

        @if($sender['automaticUrl'] !== '')
            <p class="tssg-mail-default-go">
                <a href="{!! esc_url($sender['automaticUrl']) !!}" class="tssg-link tssg-link-go">Automatic emails</a>
            </p>
        @endif
    </div>
</x-tssg.section>
