<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/payment-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Record Payment modal for the invoice edit page.

    Two modes, selected by the trigger button:
      manual  "Record Payment" button. Full form: amount,
              reference note, payment date. Records directly.
      card    "Accept Card Payment" button. Amount only; submit
              creates a Stripe Checkout session and redirects so
              the card can be taken in person. The webhook records
              the payment when Stripe confirms.

    Controlled by payment-modal.js via TSSGPaymentModal.open().
    Submit or cancel. No draft persistence.

    Uses the existing tssg-modal-* classes from header.css
    for overlay, backdrop, card, header, footer styling.
    Form-specific styles scoped under .tssg-payment-modal
    in invoice.css.
--}}

<div id="tssg-payment-modal"
     class="tssg-modal-overlay tssg-payment-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-payment-modal-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-payment-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-payment-modal-title">
                Record Payment
            </h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-payment-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body tssg-payment-body">

            {{-- Hidden context --}}
            <input type="hidden" id="tssg-payment-invoice-id" value="">

            <div class="tssg-payment-field">
                <label for="tssg-payment-amount">Amount</label>
                <div class="tssg-payment-amount-wrap">
                    <span class="tssg-payment-currency-symbol tssg-currency-symbol">{{ $currencySymbol }}</span>
                    <input type="number"
                           id="tssg-payment-amount"
                           class="widefat"
                           placeholder="0.00"
                           step="0.01"
                           min="0.01">
                </div>
                <span class="tssg-payment-balance-hint" id="tssg-payment-balance-hint"></span>
            </div>

            {{-- Manual mode fields --}}
            <div id="tssg-payment-manual-fields">
                <div class="tssg-payment-field">
                    <label for="tssg-payment-reference">Reference Note <span class="tssg-optional">(optional)</span></label>
                    <input type="text"
                           id="tssg-payment-reference"
                           class="widefat"
                           placeholder="Check #1234, Venmo, etc."
                           maxlength="255">
                </div>

                <div class="tssg-payment-field">
                    <label for="tssg-payment-date">Payment Date</label>
                    <input type="date"
                           id="tssg-payment-date"
                           class="widefat"
                           data-today="{{ current_time('Y-m-d') }}">
                </div>

                <p class="field-hint">The client receives a receipt by email once the payment is recorded.</p>
            </div>

            {{-- Card mode note --}}
            <span class="field-hint"
                  id="tssg-payment-card-note"
                  style="display: none;">
                A secure Stripe Checkout page will open to complete the card
                payment. The invoice updates automatically once Stripe
                confirms.
            </span>

            {{-- Feedback --}}
            <div class="tssg-payment-feedback" id="tssg-payment-feedback" style="display: none;">
                <span class="tssg-payment-feedback-msg"></span>
            </div>

        </div>

        {{-- Footer --}}
        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-payment-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-primary"
                    id="tssg-payment-submit">
                Record Payment
            </button>
        </div>

    </div>
</div>
