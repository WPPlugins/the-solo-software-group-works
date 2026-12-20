<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/contact-status.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The component's shouldRender() gates this view: Laravel skips it
    entirely on a draft record or an empty channel value, so no guard
    is needed here. Pill carries the status word only; the action link
    sits apart with its own spacing and brand color. A bounced address
    says what happened between the two. All logic resolved in the
    component.
--}}

<span class="contact-status{{ $note ? ' contact-status--noted' : '' }}" data-channel="{{ $channel }}">
    <span class="status-pill status-pill--{{ $pillClass }}">{{ $pillLabel }}</span>

    @if($note)
        <span class="status-note">{{ $note }}</span>
    @endif

    @if($actionType)
        <a href="#"
           class="status-action"
           data-resend-type="{{ $actionType }}"
           @if($contactId) data-contact-id="{{ $contactId }}" @endif>{{ $actionLabel }}</a>
    @endif
</span>
