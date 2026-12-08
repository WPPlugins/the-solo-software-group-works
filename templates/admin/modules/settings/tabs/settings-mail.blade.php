<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-mail.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Settings > Mail (MAIL.md, Part 20), a Works Admin's: who the
    business's email is from, the mailboxes Works signs in to, the
    checkup, and how fast mail leaves.

    The top says where emails leave from (partials.mail-default,
    MAIL.md, decision 53): the default mailbox, with Change and
    Disconnect, or, with none, the way into Mail setup.

    Sender holds the three fields the CRM's Communication tab held
    until Mail moved them here; they autosave through the settings
    save as they did. While a mailbox is the default, mail leaves from
    the mailbox's own address, so the From address goes under the
    Reply-To as the Backup From address: the address the website's
    own mailer sends from when the mailbox cannot be reached, and
    {company_email}. With no default it is the From address, second,
    and every email is sent from it. mailboxes.js moves the row and
    changes its words when an action changes which of the two it is,
    from the words on the section (data-from-*).

    The mailboxes other than the default follow (partials.mailbox-list,
    decision 54), hidden while there are none. mailboxes.js puts the
    top and the list back from MailboxHandler's answer after any
    action on a mailbox. Nothing is connected here: both lead to
    Mail setup.

    Checkup is folded under its summary (x-tssg.mail-checkup with
    summary, in the section's header), so the tab says how mail
    stands in a bar and a line and the rows open on a press, as a
    move card folds to its standing line. The list under it is the
    one Mail setup's Checkup step draws, run by mail-checkup.js. The
    status line where mail is written links here (#tssg-mail-checkup),
    and the section opens when the page is reached that way.

    Sending is the hourly limit, with the lower figure a provider
    holds the default mailbox to named under it, hidden where there
    is none.

    Variables from SettingsController::render():
      $mailSettings  (array)      email_from_name, email_from_address,
                                  email_reply_to, mail_hourly_limit
      $mailDefault   (array|null) Mailboxes::describe() of the default mailbox
      $mailOthers    (list)       Mailboxes::others(), every other connected mailbox
      $mailSetupUrl  (string)     Mail setup
      $mailChangeUrl (string)     Mail setup's Addresses step
      $mailCapNote   (string)     what the default mailbox's provider holds it to, '' for none
--}}

<h2>Mail</h2>
<p class="description">Who your emails come from, and how they are sent.</p>

@include('admin.modules.mail.partials.mail-default', [
    'automatic' => $mailDefault,
    'setupUrl'  => $mailSetupUrl,
    'changeUrl' => $mailChangeUrl,
])

<x-tssg.section
    title="Sender"
    id="tssg-mail-sender"
    hint="Who your emails come from: invoices, proposals, reminders and notices."
    data-from-label="From address"
    data-from-hint="Every email is sent from this. Use an address on your own domain. Shown to clients as {company_email}."
    data-from-label-backup="Backup From address"
    data-from-hint-backup="Sends from this if the mailbox cannot be reached. Shown to clients as {company_email}.">

    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input
                name="settings[email_from_name]"
                label="From name"
                :value="$mailSettings['email_from_name']"
                autosaveKey="email_from_name"
                description="Defaults to your company name."
            />

            @if($mailDefault === null)
                <x-tssg.setting-input
                    type="email"
                    name="settings[email_from_address]"
                    label="From address"
                    :value="$mailSettings['email_from_address']"
                    autosaveKey="email_from_address"
                    description="Every email is sent from this. Use an address on your own domain. Shown to clients as {company_email}."
                />
            @endif

            <x-tssg.setting-input
                type="email"
                name="settings[email_reply_to]"
                label="Reply-To address"
                :value="$mailSettings['email_reply_to']"
                autosaveKey="email_reply_to"
                description="Where client replies go."
            />

            @if($mailDefault !== null)
                <x-tssg.setting-input
                    type="email"
                    name="settings[email_from_address]"
                    label="Backup From address"
                    :value="$mailSettings['email_from_address']"
                    autosaveKey="email_from_address"
                    description="Sends from this if the mailbox cannot be reached. Shown to clients as {company_email}."
                />
            @endif
        </tbody>
    </table>

    <p class="description tssg-mail-sender-note">
        Emails a team member sends carry their own name and reply address from My Profile.
    </p>
</x-tssg.section>

@include('admin.modules.mail.partials.mailbox-list', [
    'mailboxes' => $mailOthers,
    'automatic' => $mailDefault !== null,
    'setupUrl'  => $mailSetupUrl,
])

<x-tssg.section
    title="Checkup"
    id="tssg-mail-checkup"
    class="tssg-mail-checkup-section"
    :collapsible="true"
    :initialCollapsed="true">

    <x-slot:titleActions>
        <x-tssg.mail-checkup :summary="true" />
    </x-slot:titleActions>

    <x-tssg.mail-checkup :summarised="true" />
</x-tssg.section>

<x-tssg.section
    title="Sending"
    id="tssg-mail-sending"
    hint="How many emails one mailbox sends in an hour. A host that is sent more than it allows stops taking mail.">

    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input-number
                name="settings[mail_hourly_limit]"
                label="Emails an hour"
                :value="$mailSettings['mail_hourly_limit']"
                :min="1"
                :step="1"
                autosave-key="mail_hourly_limit"
                description="Anything over it waits in the queue and leaves in the next hour. Keep it under what your host lets one mailbox send in an hour."
            />
        </tbody>
    </table>

    <p class="description tssg-mail-cap" data-mail-cap-note @if($mailCapNote === '') hidden @endif>{{ $mailCapNote }}</p>
</x-tssg.section>
