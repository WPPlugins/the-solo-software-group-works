<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/void-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The void modal (modules/expenses.md 4) for a bill, a payment or a
    credit, a Works Manager's: the reason, required; the entry
    reverses, a payment's allocations drop and its bills reopen, a
    credit's amount comes off its bill. expenses.js opens it with the
    kind and the record and posts tssg_af_bill_void,
    tssg_af_payment_void or tssg_af_credit_void.
--}}

<div id="tssg-books-void"
     class="tssg-modal-overlay tssg-expenses-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-books-void-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-books-void-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-books-void-title">Void</h2>
            <button type="button" class="tssg-modal-close" id="tssg-books-void-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p class="tssg-modal-message" id="tssg-books-void-message"></p>

            <div class="tssg-expenses-modal-field">
                <label for="tssg-books-void-reason">Reason</label>
                <textarea id="tssg-books-void-reason" class="widefat" rows="2" placeholder="Why it is voided"></textarea>
            </div>

            <div class="tssg-send-feedback" id="tssg-books-void-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-books-void-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-books-void-submit">Void</button>
        </div>

    </div>
</div>
