<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/modals/apply-deposit-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Apply Deposit modal for the invoice edit page (INVOICES.md, Deposit
    Chain). Opened by the "Apply Deposit" button in the actions panel;
    lists the client's deposits this invoice can take. A deposit applied
    to another live invoice moves, and a deposit larger than the balance
    leaves Credit on Account: the server asks first in both cases, and
    the question shows in the feedback line with the submit button
    relabelled until the person answers or picks another deposit.

    Mounted at page level so its bindings survive an actions-panel
    refresh. The options come from the apply-deposit-options partial and
    are refreshed in place (#tssg-apply-deposit-select).

    Controlled by deposit-apply.js.
--}}

<div id="tssg-apply-deposit-modal"
     class="tssg-modal-overlay tssg-apply-deposit-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-apply-deposit-modal-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-apply-deposit-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-apply-deposit-modal-title">
                Apply Deposit
            </h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-apply-deposit-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">

            <input type="hidden" id="tssg-apply-deposit-invoice-id" value="{{ $model->id }}">

            <div class="tssg-payment-field">
                <label for="tssg-apply-deposit-select">Deposit invoice</label>
                <select id="tssg-apply-deposit-select" class="widefat">
                    @include('admin.modules.invoice.sections.modals.apply-deposit-options', [
                        'applicableDeposits' => $applicableDeposits ?? [],
                    ])
                </select>
                <p class="field-hint" id="tssg-apply-deposit-detail" hidden></p>
            </div>

            <div class="tssg-payment-feedback" id="tssg-apply-deposit-feedback" style="display: none;">
                <span class="tssg-payment-feedback-msg"></span>
            </div>

        </div>

        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-apply-deposit-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-primary"
                    id="tssg-apply-deposit-submit"
                    disabled>
                Apply Deposit
            </button>
        </div>

    </div>
</div>
