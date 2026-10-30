<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/sidebar/proposal-send-action.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Send / Resend button for the actions panel.

    The only part of the panel whose visibility and label follow
    state that changes without a reload: a draft becomes sendable
    the moment a client is attached, and sending turns Send into
    Resend. It lives in the #tssg-region-send-action region so
    proposal-refresh.js can swap it in place.

    The resolved recipient rides on the button rather than the
    panel, because the panel wrapper survives the swap while its
    contents do not, and the recipient changes with the client.

    Data: $model, $sendRecipient (AbstractProposalEditController).
--}}

@if($model->canSend() || $model->canResend())
    <button type="button"
            class="tssg-send-btn tssg-doc-send-btn tssg-btn-primary"
            id="tssg-proposal-send"
            data-recipient-name="{{ $sendRecipient['name'] }}"
            data-recipient-email="{{ $sendRecipient['email'] }}">
        @if($model->canSend())
            <span class="dashicons dashicons-email-alt"></span>
            Send to Client
        @else
            <span class="dashicons dashicons-controls-repeat"></span>
            Resend
        @endif
    </button>
@endif
