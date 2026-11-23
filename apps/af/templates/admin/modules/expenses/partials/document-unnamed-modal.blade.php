<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/document-unnamed-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Done on a draft that has details and is not finished: finish it,
    or discard it. One modal for the expense, the bill and the trip
    editors, on the tssg-modal-* classes of header.css; expenses.js
    binds it through TSSGFormModal, holds Done with tssg:before-leave
    while the unfinished banner shows, and posts the discard action
    the host names (the account page's mould).

    Variables: $model (the draft), $kind, $discardAction, $idName,
    $modalTitle, $modalMessage, $keepLabel
--}}

<div id="tssg-unnamed-modal"
     class="tssg-modal-overlay tssg-expenses-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-unnamed-modal-title"
     data-model-id="{{ (int) $model->id }}"
     data-kind="{{ $kind }}"
     data-discard-action="{{ $discardAction }}"
     data-id-name="{{ $idName }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-unnamed-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-unnamed-modal-title">{{ $modalTitle }}</h2>
            <button type="button" class="tssg-modal-close" id="tssg-unnamed-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p class="tssg-modal-message">{{ $modalMessage }}</p>

            <div class="tssg-send-feedback" id="tssg-unnamed-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-unnamed-discard">Discard</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-unnamed-name">{{ $keepLabel }}</button>
        </div>

    </div>
</div>
