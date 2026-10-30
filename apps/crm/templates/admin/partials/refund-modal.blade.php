<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/refund-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Issue Refund modal for invoice edit page.

    Opened by the "Issue Refund" button in the invoice
    actions sidebar. Follows the payment-modal pattern.

    Controlled by refund-modal.js via TSSGRefundModal.open().
    Submit or cancel. No draft persistence.

    Uses the existing tssg-modal-* classes from header.css
    for overlay, backdrop, card, header, footer styling.
    Form-specific styles scoped under .tssg-refund-modal
    in invoice.css.

    Variables from InvoiceEditController:
      $refundableAmount    float   max refundable
      $hasStripePayments   bool    whether Stripe was used
      $stripeCardDetail    ?string "Visa ending in 4242"
      $refundAppliedCredit ?array  credits this refund touches; passed
                                   through to the disposition partial,
                                   which owns its own empty case
--}}

<div id="tssg-refund-modal"
     class="tssg-modal-overlay tssg-refund-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-refund-modal-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-refund-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-refund-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-refund-modal-title">
                Issue Refund
            </h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-refund-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body tssg-refund-body">

            {{-- Hidden context --}}
            <input type="hidden" id="tssg-refund-invoice-id" value="">

            <div class="tssg-refund-field">
                <label for="tssg-refund-amount">Refund Amount</label>
                <div class="tssg-payment-amount-wrap">
                    <span class="tssg-payment-currency-symbol tssg-currency-symbol">{{ $currencySymbol }}</span>
                    <input type="number"
                           id="tssg-refund-amount"
                           class="widefat"
                           placeholder="0.00"
                           step="0.01"
                           min="0.01">
                </div>
                <span class="tssg-refund-max-hint" id="tssg-refund-max-hint"></span>
            </div>

            {{-- Refreshed in place by InvoiceViewRefreshHandler. The
                 modal itself is built once with the page and keeps its
                 bindings, so the part that depends on money state has
                 to be its own region, the way the apply-credit select
                 already is. --}}
            <div id="tssg-region-refund-credit">
                @include('admin.partials.refund-credit-disposition')
            </div>

            <div class="tssg-refund-field">
                <label for="tssg-refund-reason">Reason (optional)</label>
                <textarea id="tssg-refund-reason"
                          class="widefat"
                          rows="3"
                          placeholder="Reason for this refund (optional)..."
                          maxlength="1000"></textarea>
            </div>

            {{-- Stripe payment info + override toggle --}}
            <div class="tssg-refund-stripe-info" id="tssg-refund-stripe-section" style="display: none;">
                <div class="tssg-refund-method-display">
                    <span class="dashicons dashicons-info-outline"></span>
                    <span id="tssg-refund-method-label">Original payment: Stripe</span>
                </div>
                <label class="tssg-refund-stripe-toggle">
                    <input type="checkbox" id="tssg-refund-skip-stripe" value="1">
                    <span>Refund recorded outside of Stripe</span>
                </label>
                <span class="tssg-refund-stripe-hint">
                    When checked, no refund will be sent through Stripe.
                    Use this if you have already refunded the client by other means.
                </span>
            </div>

            {{-- Feedback --}}
            <div class="tssg-refund-feedback" id="tssg-refund-feedback" style="display: none;">
                <span class="tssg-refund-feedback-msg"></span>
            </div>

        </div>

        {{-- Footer --}}
        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-refund-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-danger"
                    id="tssg-refund-submit">
                Issue Refund
            </button>
        </div>

    </div>
</div>
