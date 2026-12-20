<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-mail.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Settings > Mail (MAIL.md, Part 20), a Works Admin's: who the
    business's email is from, the mailboxes Works signs in to, the
    checkup, and how fast mail leaves.

    The top is the one box that covers automatic email
    (partials.mail-default, MAIL.md, decisions 53, 59 and 190):
    Automatic emails send from, the default mailbox with Change
    mailbox, Disconnect and a way to send a test email, or, with
    none, the way into Set up automatic email; and under it the
    sender's fields the CRM's Communication tab held until Mail moved
    them here, which autosave through the settings save as they did.
    The partial decides where the From address stands, so the answer
    to an action on a mailbox draws it right.

    The mailboxes other than the default follow (partials.mailbox-list,
    decision 54), hidden while there are none. Where the Mailboxes pages
    are here, the Mailboxes card stands in the list's place (decision 55,
    partials.mail-mailboxes-card): the tally, any mailbox Works could not
    reach and Manage mailboxes, with Work email for new teammates as a
    section of its own under it (decision 192). mailboxes.js puts the
    top and the list back from MailboxHandler's answer after any
    action on a mailbox, and has the checkup run again, since it was
    read against the mailbox before (decision 66). Nothing is
    connected here: Change mailbox leads to Mail setup.

    Checkup is folded under its summary (partials.mail-checkup-section),
    so the tab says how mail stands in a bar and a line and the rows
    open on a press, as a move card folds to its standing line. Mail
    setup's Checkup step draws the same section open. The status line
    where mail is written links here (#tssg-mail-checkup), and the
    section opens when the page is reached that way.

    Hourly sending limit (MAIL.md, Pacing; decision 193): empty is
    automatic, and Works keeps under the host's own limit. Under it,
    the lower figure a provider holds the default mailbox to, hidden
    where there is none; what Works does while it is empty; and how to
    send more an hour, by asking the host. Only a host Works detected
    is named (HostCaps), Bluehost on Bluehost and your host elsewhere.

    Variables from SettingsController::render():
      $mailSettings  (array)      mail_hourly_limit
      $mailDefault   (array|null) Mailboxes::describe() of the default mailbox
      $mailSender    (array)      SettingsController::mailSender(), the sender's fields and lines
      $mailOthers    (list)       Mailboxes::others(), every other connected mailbox
      $mailSetupUrl  (string)     Mail setup
      $mailChangeUrl (string)     Mail setup's Mailbox step
      $mailTestUrl   (string)     Mail setup's Test step
      $mailCapNote   (string)     what the default mailbox's provider holds it to, '' for none
      $mailLimitLine (string)     what the field says under it, with the fifth a list leaves where the build sends to lists
      $mailLimitNote (string)     HostCaps::note(), what Works holds to while the field is empty, '' for none
      $mailMoreAnHour (string)    HostCaps::hint(), how to send more an hour, '' at a provider
      $mailCard      (array|null) MailboxesListController::card(), where the card stands in the list's place
      $mailTeammates (array|null) MailboxesListController::teammates(), where the option is drawn
--}}

<h2>Mail</h2>
<p class="description">Who your emails come from, and how they are sent.</p>

@include('admin.modules.mail.partials.mail-default', [
    'automatic' => $mailDefault,
    'setupUrl'  => $mailSetupUrl,
    'changeUrl' => $mailChangeUrl,
    'testUrl'   => $mailTestUrl,
    'sender'    => $mailSender,
])

{{-- The paid edition's Mailboxes card stands in the list's place and
     leads to the Mailboxes page (decision 55); the free edition keeps
     the list, since it connects one mailbox at a time. --}}
@if($mailCard !== null)
    @includeIf('admin.modules.mail.partials.mail-mailboxes-card', $mailCard)

    {{-- Work email for new teammates, a section of its own (decision 192). --}}
    @if($mailTeammates !== null)
        @includeIf('admin.modules.mail.partials.mail-teammates-option', $mailTeammates)
    @endif
@else
    @include('admin.modules.mail.partials.mailbox-list', [
        'mailboxes' => $mailOthers,
        'automatic' => $mailDefault !== null,
    ])
@endif

@include('admin.modules.mail.partials.mail-checkup-section', ['folded' => true])

<x-tssg.section
    title="Hourly sending limit"
    id="tssg-mail-sending"
    hint="Hosts cap how many emails a domain sends an hour. Go over and the host blocks all of the domain's email, your phone's too, until the hour is up.">

    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input-number
                name="settings[mail_hourly_limit]"
                label="Emails an hour"
                :value="$mailSettings['mail_hourly_limit']"
                :min="1"
                :step="1"
                placeholder="Automatic"
                autosave-key="mail_hourly_limit"
                :description="$mailLimitLine"
            />
        </tbody>
    </table>

    <p class="description tssg-mail-cap" data-mail-cap-note @if($mailCapNote === '') hidden @endif>{{ $mailCapNote }}</p>
    @if($mailLimitNote !== '')
        <p class="description tssg-mail-limit">{{ $mailLimitNote }}</p>
    @endif
    @if($mailMoreAnHour !== '')
        <p class="description tssg-mail-more">{{ $mailMoreAnHour }}</p>
    @endif
</x-tssg.section>

{{-- Moving and backups (MAIL.md, Part 15): export, the scheduled
     backup, the cache and the change-host assistant. Paid. --}}
@includeIf('admin.modules.mail.partials.mail-moving-section')

{{-- The after-hours reply and the morning digest (MAIL.md, Part 14). Paid. --}}
@includeIf('admin.modules.mail.partials.mail-away-section')
