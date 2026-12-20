<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/correspondence-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    One row of the Conversation panel (x-tssg.correspondence): who and
    when, then the subject or a text's words, with an email count where
    the row is a conversation and the unread dot before who while any
    of its emails waits unread. The whole row is the link where the
    viewer may open what it leads to, and plain words where they may
    not. A row past the panel's limit waits hidden for See all.

    $row: who, line, url, when, stamp, iso, unread, count, hidden, incoming
--}}

<li class="tssg-correspondence-row{{ $row['unread'] ? ' is-unread' : '' }}{{ $row['incoming'] ? ' is-in' : '' }}"
    @if($row['hidden']) hidden data-correspondence-more @endif>
    @if($row['url'] !== '')
        <a class="tssg-correspondence-press" href="{!! esc_url($row['url']) !!}">
            @include('admin.components.partials.correspondence-row-words', ['row' => $row])
        </a>
    @else
        <div class="tssg-correspondence-press">
            @include('admin.components.partials.correspondence-row-words', ['row' => $row])
        </div>
    @endif
</li>
