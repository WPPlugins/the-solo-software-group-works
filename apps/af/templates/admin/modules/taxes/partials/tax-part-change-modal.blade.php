<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-part-change-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Change percentage modal (modules/taxes.md 4), on the rate
    page: the new percentage and From, the first day it applies. It
    ends the current percentage the day before and starts the new one,
    so the note says what stays: taxes.js writes it for the chosen day
    ("The old percentage stays on every invoice issued before Dec 1,
    2026.") and posts tssg_af_tax_part_change. From is any day after
    the last entry that used the percentage; an earlier one is refused
    by TaxService with the invoice and the first day that works, shown
    in place.

    Variables: $today
--}}

<div id="tssg-tax-part-change-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-part-change-title"
     data-today="{{ $today }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-part-change-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-part-change-title">Change percentage</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-part-change-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-taxes-modal-field">
                <strong id="tssg-tax-part-change-label"></strong>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-part-change-percent">New percentage</label>
                        <div class="tssg-taxes-amount-wrap is-percent">
                            <input type="text" id="tssg-tax-part-change-percent" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                            <span class="tssg-taxes-amount-symbol" aria-hidden="true">%</span>
                        </div>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-part-change-from">From</label>
                        <input type="date" id="tssg-tax-part-change-from" class="widefat" value="{{ $today }}" autocomplete="off">
                    </div>
                </div>
            </div>

            <p class="field-hint" id="tssg-tax-part-change-note" aria-live="polite"></p>

            <div class="tssg-send-feedback" id="tssg-tax-part-change-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-part-change-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-part-change-submit">Change percentage</button>
        </div>

    </div>
</div>
