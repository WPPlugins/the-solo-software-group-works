<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/record-send-email.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- The envelope sits among an address's status rows, beside the
     address it writes to, and is greyed while the address reads
     Bounced, the row above it saying why. On a draft client it waits
     hidden in a draft gate for the save that keeps the client. The
     button stands in a record's Actions. --}}
@if($variant === 'envelope')
    <span class="contact-status{{ $gated ? ' tssg-draft-gate' : '' }}" data-channel="envelope" @if($gated) hidden @endif>
        @if($bounced)
            <span class="status-action" aria-disabled="true"><span class="dashicons dashicons-email" aria-hidden="true"></span>Send Email<span class="screen-reader-text">: email to this address bounced</span></span>
        @else
            <a href="#"
               class="status-action"
               data-crm-mail-model="{{ $model }}"
               data-crm-mail-id="{{ $id }}"
               data-crm-mail-to="{{ $to }}"
               aria-label="Send an email to {{ $whom }}"><span class="dashicons dashicons-email" aria-hidden="true"></span>Send Email</a>
        @endif
    </span>
@else
    <button type="button"
            class="tssg-send-btn"
            data-crm-mail-model="{{ $model }}"
            data-crm-mail-id="{{ $id }}"
            data-crm-mail-to="{{ $to }}">
        <span class="dashicons dashicons-email"></span>
        Send Email
    </button>
@endif
