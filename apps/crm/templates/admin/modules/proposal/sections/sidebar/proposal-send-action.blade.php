<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/sidebar/proposal-send-action.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Send / Resend for the actions panel, with the answer staff record
    by hand beside each: Mark as Sent beside Send, for a proposal the
    client already has, and Mark as Declined beside Resend, for an
    answer the client gave some other way.

    The only part of the panel whose visibility and label follow
    state that changes without a reload: a draft becomes sendable
    the moment a client is attached, and sending turns Send into
    Resend. It lives in the #tssg-region-send-action region so
    proposal-refresh.js can swap it in place.

    The resolved recipient rides on the button rather than the
    panel, because the panel wrapper survives the swap while its
    contents do not, and the recipient changes with the client.

    doc-send.js asks the server for Mark as Sent's confirm as the
    button is pressed (ProposalService::markSentQuestion()), and
    proposal-actions.js opens the decline modal, which says what the
    mark does. Mark as Declined shows while the client could still
    answer (canReject()), so not on a proposal past its expiry.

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

@if($model->canSend())
    <button type="button"
            class="tssg-send-btn tssg-doc-mark-sent-btn tssg-btn-secondary"
            id="tssg-proposal-mark-sent">
        <span class="dashicons dashicons-yes"></span>
        Mark as Sent
    </button>
@elseif($model->canReject())
    <button type="button"
            class="tssg-send-btn tssg-btn-secondary"
            id="tssg-proposal-mark-declined">
        <span class="dashicons dashicons-dismiss"></span>
        Mark as Declined
    </button>
@endif
