<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mailbox-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The connected mailboxes on Settings > Mail other than the default,
    which has the top of the tab to itself (partials.mail-default;
    MAIL.md, decisions 53 and 54): Other mailboxes, or Mailboxes while none is
    the default. A row a mailbox (Mailboxes::others()), with its
    server, how it stood the last time Works used it, and its two
    actions: Make default (tssg_mailbox_automatic) and Disconnect
    (tssg_mailbox_disconnect), which asks first and says what Works
    forgets. The section is hidden while there is no other mailbox,
    so one mailbox is never listed twice. mailboxes.js posts both
    actions and puts this section back from the answer, so the list
    is drawn here and nowhere else.

    A mailbox is connected in Mail setup, never here, and Mail setup
    makes the one it connects the default, so the list has no way in:
    Change mailbox on the top is it (MAIL.md, decision 59).

    At a desk this is the tab's own table. On a phone a row is core's
    card (tssg-list-table--cards, the list sheet brought for a phone
    by SharedAssets::listCards()): the address with its status beside
    it, the server's last words under the address where there are
    any, then the server and the actions.

    The paid edition also says how reading each mailbox stands
    (partials.mail-reading, through @includeIf), and a row writes the
    line twice. Under the address is where a desk reads it. On a
    phone a sentence there has only the width the status pill leaves
    the address, so the card reads it from a cell of its own
    (tssg-card-wide), which is the one way a card gives a line its
    whole width. mail.css shows one of the two at a time. The cell is
    written only where describe() answers a reading state, so the
    free edition's row has four cells as before.

    Variables:
      $mailboxes (list)   Mailboxes::others(): describe() of each: id,
                          address, made, server, status, error,
                          automatic, and reading's three
      $automatic (bool)   whether a mailbox is the default
--}}

<x-tssg.section
    :title="$automatic ? 'Other mailboxes' : 'Mailboxes'"
    id="tssg-mail-mailboxes"
    hint="Connected and ready. Make default sends your emails from one of these."
    class="tssg-mail-mailboxes"
    :hidden="$mailboxes === []">

    @if($mailboxes !== [])
        <div class="tssg-list-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-mailbox-table">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Mailbox</th>
                        <th class="manage-column">Server</th>
                        <th class="manage-column">Status</th>
                        <th class="manage-column"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($mailboxes as $mailbox)
                        <tr data-mailbox="{{ $mailbox['id'] }}" data-address="{{ $mailbox['address'] }}">
                            <td class="column-primary" data-label="Mailbox">
                                <span class="tssg-mailbox-address">{{ $mailbox['address'] }}</span>
                                @if($mailbox['made'])
                                    <span class="tssg-badge tssg-mailbox-made">Made by Works</span>
                                @endif
                                @include('admin.modules.mail.partials.mail-server-words', ['sentence' => $mailbox['error'], 'words' => $mailbox['error_words']])
                                @includeIf('admin.modules.mail.partials.mail-reading', ['mailbox' => $mailbox])
                            </td>
                            <td class="tssg-card-start" data-label="Server">{{ $mailbox['server'] }}</td>
                            <td class="tssg-card-aside" data-label="Status">
                                <span class="tssg-status-pill" data-state="{{ $mailbox['error'] !== '' ? 'warning' : 'ok' }}">
                                    <span class="tssg-status-pill-dot"></span>
                                    {{ $mailbox['error'] !== '' ? 'Not reached' : 'Connected' }}
                                </span>
                            </td>
                            @if($mailbox['reading'] !== '')
                                <td class="tssg-card-wide tssg-mailbox-reading" data-label="">
                                    @includeIf('admin.modules.mail.partials.mail-reading', ['mailbox' => $mailbox])
                                </td>
                            @endif
                            <td class="tssg-card-actions tssg-mailbox-actions" data-label="">
                                <button type="button" class="tssg-link" data-mailbox-automatic>Make default</button>
                                <button type="button" class="tssg-link" data-mailbox-disconnect>Disconnect</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-tssg.section>
