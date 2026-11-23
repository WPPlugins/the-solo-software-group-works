<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-threshold-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    A year's own 1099 threshold, on the Taxes settings tab: the
    business's figure for the year, saved over the shipped one
    (tssg_af_1099_threshold_save), and Use the shipped figure, which
    clears it (tssg_af_1099_threshold_clear), drawn while the year has
    one. taxes.js binds it through TSSGFormModal and fills it from the
    row.

    Variables: $currencySymbol
--}}

<div id="tssg-tax-threshold-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-threshold-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-threshold-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-threshold-title">1099 threshold</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-threshold-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p class="tssg-modal-message" id="tssg-tax-threshold-shipped"></p>

            <div class="tssg-taxes-modal-field">
                <label for="tssg-tax-threshold-amount">Your figure</label>
                <div class="tssg-taxes-amount-wrap">
                    <span class="tssg-taxes-amount-symbol" aria-hidden="true">{{ $currencySymbol }}</span>
                    <input type="text" id="tssg-tax-threshold-amount" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                </div>
                <span class="field-hint">A contractor paid this much or more in the year is due a 1099-NEC.</span>
            </div>

            <div class="tssg-send-feedback" id="tssg-tax-threshold-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-threshold-clear" hidden>Use the shipped figure</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-threshold-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-threshold-submit">Save</button>
        </div>

    </div>
</div>
