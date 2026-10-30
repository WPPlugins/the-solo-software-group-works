// assets/js/public/invoice-pay.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Public invoice payment form controller.
 *
 * Sends AJAX to create a Stripe Checkout Session and redirects to
 * the Stripe hosted page. Auth uses the invoice public_token instead
 * of a WP nonce since clients are unauthenticated.
 *
 * Listens for tssg:promo-applied / tssg:promo-removed (fired by
 * promo-code-apply.js) and re-prefills the amount, max, hint, and
 * pay button state from the server-recomputed balance, so the form
 * tracks the document when a code changes the total.
 *
 * Data attributes on #tssg-invoice-pay-form:
 *   data-invoice-id    Invoice ID
 *   data-balance-due   Current balance (for validation)
 *   data-public-token  Invoice public token (auth)
 *
 * Requires: TSSGPublic (public-core.js)
 */

(function () {
    'use strict';

    var $form = document.getElementById('tssg-invoice-pay-form');
    if (!$form || !window.TSSGPublic) return;

    var invoiceId   = $form.dataset.invoiceId;
    var balanceDue  = parseFloat($form.dataset.balanceDue) || 0;
    var publicToken = $form.dataset.publicToken;

    var $amount   = document.getElementById('tssg-pay-amount');
    var $payBtn   = document.getElementById('tssg-pay-btn');
    var $feedback = document.getElementById('tssg-pay-feedback');
    var $hint     = document.getElementById('tssg-pay-hint');

    if (!$amount || !$payBtn) return;

    setBalance(balanceDue, null);
    $amount.min = '0.01';

    /**
     * Point the form at a new balance: prefill, clamp ceiling, hint,
     * and button state. The hint label comes server-formatted when a
     * promo response provides one.
     */
    function setBalance(newBalance, label) {
        balanceDue = Math.max(parseFloat(newBalance) || 0, 0);

        $form.dataset.balanceDue = balanceDue.toFixed(2);
        $amount.value = balanceDue.toFixed(2);
        $amount.max   = balanceDue.toFixed(2);
        $payBtn.disabled = (balanceDue <= 0);

        if ($hint && label) {
            $hint.textContent = 'Balance due: ' + label;
        }
    }

    // Promo apply/remove recomputes totals server-side; reflect the
    // returned balance here.
    function onPromoChange(e) {
        var totals = e.detail && e.detail.data && e.detail.data.totals;
        if (!totals) return;

        setBalance(totals.balance_due, totals.balance_due_label || null);
    }

    document.addEventListener('tssg:promo-applied', onPromoChange);
    document.addEventListener('tssg:promo-removed', onPromoChange);

    $amount.addEventListener('input', function () {
        var val = parseFloat($amount.value) || 0;
        if (val > balanceDue) $amount.value = balanceDue.toFixed(2);
        $payBtn.disabled = (val <= 0 || balanceDue <= 0);
    });

    $payBtn.addEventListener('click', function () {
        var amount = parseFloat($amount.value) || 0;

        if (amount <= 0 || amount > balanceDue) {
            TSSGPublic.showFeedback($feedback, 'Please enter a valid payment amount.', 'error');
            return;
        }

        TSSGPublic.submit({
            action:  'tssg_stripe_create_session',
            payload: {
                invoice_id: invoiceId,
                amount:     amount.toFixed(2),
            },
            publicToken: publicToken,
            button:      $payBtn,
            feedback:    $feedback,
            errorText:   'Unable to start payment.',
            onSuccess:   function (data) {
                // Hand off to Stripe's hosted page. A success envelope
                // with no URL is still a dead end, so it reports rather
                // than leaving the button looking ready.
                if (data.url) {
                    TSSGPublic.setBusy($payBtn, true, { busyText: 'Redirecting...' });
                    window.location.href = data.url;
                    return;
                }

                TSSGPublic.showFeedback($feedback, 'No checkout URL returned.', 'error');
            },
        });
    });
})();
