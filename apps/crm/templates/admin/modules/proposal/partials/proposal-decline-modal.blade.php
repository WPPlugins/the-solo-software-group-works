<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/partials/proposal-decline-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Mark as Declined: staff record an answer the client gave some
    other way (ProposalService::decline()). The modal says what the
    mark does before it is confirmed and takes the reason the client
    gave, which may be left empty.

    Controlled by proposal-actions.js through TSSGFormModal. It sits
    outside the send region, so its bindings survive the region's
    swaps, and it is in the page whatever the status, because a
    proposal sent from this page becomes one that can be declined
    without a reload.

    Uses the shared tssg-modal-* classes from header.css.

    Data: $model.
--}}

<div id="tssg-proposal-decline-modal"
     class="tssg-modal-overlay"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-proposal-decline-title"
     aria-describedby="tssg-proposal-decline-message"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-proposal-decline-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-proposal-decline-title">Mark as Declined</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-proposal-decline-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body">
            {{-- One line: the message keeps its line breaks (pre-line). --}}
            <p class="tssg-modal-message" id="tssg-proposal-decline-message">Record that the client declined this {{ strtolower($model->typeLabel()) }}? Its status becomes Rejected and its reminders stop.@if(!empty($model->discount_code)) The promo code on it gets its use back.@endif The client gets no message. It can still be revised and sent again.</p>

            <div class="field tssg-proposal-decline-field">
                <label for="tssg-proposal-decline-reason"><strong>Reason (optional)</strong></label>
                <textarea id="tssg-proposal-decline-reason"
                          class="widefat"
                          rows="3"
                          maxlength="1000"
                          placeholder="What the client said"></textarea>
            </div>

            {{-- Feedback --}}
            @include('admin.partials.send-feedback', ['id' => 'tssg-proposal-decline-feedback'])
        </div>

        {{-- Footer --}}
        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-proposal-decline-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-danger"
                    id="tssg-proposal-decline-submit">
                Mark as Declined
            </button>
        </div>

    </div>
</div>
