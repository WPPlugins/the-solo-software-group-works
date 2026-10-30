// assets/js/public/invoice-refund-request.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Public refund request modal.
 *
 * Self-contained modal on the client-facing invoice page. Opened
 * by the "Request a Refund" trigger. Submits to tssg_invoice_request_refund
 * (nopriv) using public_token auth.
 *
 * Reads config from data attributes on #tssg-refund-request-trigger:
 *   data-invoice-id, data-public-token, data-refundable, data-allow-partial
 *
 * Requires: TSSGPublic (public-core.js)
 */

(function () {
    'use strict';

    var $trigger = document.getElementById('tssg-refund-request-trigger');
    if (!$trigger || !window.TSSGPublic) return;

    var invoiceId    = $trigger.dataset.invoiceId;
    var publicToken  = $trigger.dataset.publicToken;
    var refundable   = parseFloat($trigger.dataset.refundable) || 0;
    var allowPartial = $trigger.dataset.allowPartial === '1';

    var $modal    = document.getElementById('tssg-refund-modal');
    var $backdrop = document.getElementById('tssg-refund-modal-backdrop');
    var $close    = document.getElementById('tssg-refund-modal-close');
    var $cancel   = document.getElementById('tssg-refund-modal-cancel');
    var $submit   = document.getElementById('tssg-refund-modal-submit');
    var $amount   = document.getElementById('tssg-refund-modal-amount');
    var $reason   = document.getElementById('tssg-refund-modal-reason');
    var $feedback = document.getElementById('tssg-refund-modal-feedback');

    if (!$modal || !$submit) return;

    function closeModal() {
        $modal.classList.remove('is-open');
    }

    $trigger.addEventListener('click', function () {
        $modal.classList.add('is-open');
        TSSGPublic.hideFeedback($feedback);

        if ($reason) { $reason.value = '';                       $reason.disabled = false; }
        if ($amount) { $amount.value = refundable.toFixed(2);    $amount.disabled = false; }
        if ($submit) { $submit.disabled = false; $submit.textContent = 'Submit Request'; }
    });

    if ($close)    $close.addEventListener('click', closeModal);
    if ($cancel)   $cancel.addEventListener('click', closeModal);
    if ($backdrop) $backdrop.addEventListener('click', closeModal);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && $modal.classList.contains('is-open')) {
            closeModal();
        }
    });

    $submit.addEventListener('click', function () {
        var reason = ($reason && $reason.value || '').trim();
        var amount = allowPartial && $amount
            ? parseFloat($amount.value) || 0
            : refundable;

        if (amount <= 0 || amount > refundable + 0.01) {
            TSSGPublic.showFeedback($feedback, 'Please enter a valid refund amount.', 'error');
            return;
        }

        TSSGPublic.submit({
            action:  'tssg_invoice_request_refund',
            payload: {
                invoice_id: invoiceId,
                amount:     amount.toFixed(2),
                reason:     reason,
            },
            publicToken: publicToken,
            button:      $submit,
            feedback:    $feedback,
            busyText:    'Submitting...',
            errorText:   'Failed to submit request.',
            onSuccess:   function (data) {
                TSSGPublic.showFeedback($feedback,
                    data.message || 'Refund request submitted.', 'success');

                // Lock the form after success and reload to show the pending state.
                $submit.disabled = true;
                $submit.textContent = 'Request Submitted';
                if ($reason) $reason.disabled = true;
                if ($amount) $amount.disabled = true;

                setTimeout(function () {
                    closeModal();
                    window.location.reload();
                }, 1800);
            },
        });
    });
})();
