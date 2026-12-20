<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/correspondence-row-words.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    What a Conversation panel row says (partials.correspondence-row),
    inside its link or without one: the dot and who, when, and under
    them the subject or the words and the email count.

    $row: who, line, when, stamp, iso, unread, count, incoming
--}}

<span class="tssg-correspondence-top">
    @if($row['unread'])
        <span class="tssg-correspondence-dot" aria-hidden="true"></span>
        <span class="screen-reader-text">Unread:</span>
    @endif
    <span class="tssg-correspondence-who">{{ $row['who'] }}</span>
    <time class="tssg-correspondence-when" datetime="{{ $row['iso'] }}" title="{{ $row['stamp'] }}">{{ $row['when'] }}</time>
</span>
<span class="tssg-correspondence-bottom">
    <span class="tssg-correspondence-line">{{ $row['line'] }}</span>
    @if($row['count'] !== '')
        <span class="tssg-correspondence-count">{{ $row['count'] }}</span>
    @endif
</span>
