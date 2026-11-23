<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-reopen-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Reopen, on the period page (modules/taxes.md 4): a filed period
    with no payment on it, the agency's latest filed one, with the
    reason the activity keeps. taxes.js binds it through TSSGFormModal
    and posts tssg_af_tax_period_reopen; FilingService holds the rules
    and answers a refusal in place.

    Variables: $model TaxPeriod
--}}

<div id="tssg-tax-reopen-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-reopen-title"
     data-period-id="{{ $model->id }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-reopen-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-reopen-title">Reopen {{ $model->label() }}</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-reopen-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p>The figures follow the journal again and the period reads To file. Reopen it only to file the return over; what you already sent the agency does not change here.</p>

            <div class="tssg-taxes-modal-field">
                <label for="tssg-tax-reopen-reason">Why</label>
                <textarea id="tssg-tax-reopen-reason" class="widefat" rows="3" maxlength="500" placeholder="e.g. Filed an amended return" autocomplete="off"></textarea>
            </div>

            <div class="tssg-send-feedback" id="tssg-tax-reopen-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-reopen-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-tax-reopen-submit">Reopen</button>
        </div>

    </div>
</div>
