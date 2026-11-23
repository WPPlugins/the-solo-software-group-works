// assets/js/admin/payment-modal.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Payment modal controller. One modal, two modes, selected by
 * the trigger button:
 *
 *   manual  "Record Payment" button. Full form: amount,
 *           reference note, payment date. Records directly.
 *   card    "Accept Card Payment" button. Amount only; submit
 *           creates a Stripe Checkout session and redirects so
 *           the card can be taken in person. The webhook records
 *           the payment when Stripe confirms.
 *
 * Trigger button contract:
 *   class="tssg-record-payment-btn" or "tssg-accept-card-btn"
 *   data-invoice-id="123"     (required)
 *   data-balance-due="500.00" (required, for hint + default)
 *
 * On manual success: refreshes the invoice regions in place
 * (status, actions, payment history, activity, balance), then
 * closes. On card success: navigates to Stripe Checkout.
 *
 * Requires: jQuery, TSSGAjax, TSSGViewRefresh, TSSGFormModal, TSSGFormat
 */

jQuery(function ($) {
    'use strict';

    var $modal = $('#tssg-payment-modal');
    if (!$modal.length) return;

    var $title        = $('#tssg-payment-modal-title');
    var $invoiceId    = $('#tssg-payment-invoice-id');
    var $amount       = $('#tssg-payment-amount');
    var $reference    = $('#tssg-payment-reference');
    var $date         = $('#tssg-payment-date');
    var $balanceHint  = $('#tssg-payment-balance-hint');
    var $manualFields = $('#tssg-payment-manual-fields');
    var $cardNote     = $('#tssg-payment-card-note');
    var $submitBtn    = $('#tssg-payment-submit');

    var mode = 'manual';

    var modal = TSSGFormModal.bind({
        modal:       $modal,
        backdrop:    $('#tssg-payment-backdrop'),
        closeBtn:    $('#tssg-payment-close'),
        cancelBtn:   $('#tssg-payment-cancel'),
        submitBtn:   $submitBtn,
        feedback:    $('#tssg-payment-feedback'),
        focusOnOpen: $amount,
        resetForm:   resetForm,
        onSubmit:    submit,
    });

    // Public API for the triggers
    window.TSSGPaymentModal = {
        open:  open,
        close: modal.close,
    };

    function open(opts) {
        opts = opts || {};
        mode = opts.mode === 'card' ? 'card' : 'manual';

        var balance = parseFloat(opts.balanceDue) || 0;
        modal.open();
        applyMode();
        $invoiceId.val(opts.invoiceId || '');
        $amount.val(balance > 0 ? balance.toFixed(2) : '');
        $amount.attr('max', balance.toFixed(2));
        $balanceHint.text('Balance due: ' + TSSGFormat.fmtCurrency(balance));
        // The site's day, as the server gives it. The browser's UTC
        // day is tomorrow through an evening west of Greenwich, and
        // this date is the one the payment is counted on.
        $date.val($date.attr('data-today') || '');
    }

    // Mode-dependent chrome. Re-run after any busy(false), since
    // TSSGFormModal restores the bind-time submit label.
    function applyMode() {
        var card = mode === 'card';
        $title.text(card ? 'Accept Card Payment' : 'Record Payment');
        $submitBtn.text(card ? 'Continue to Checkout' : 'Record Payment');
        $manualFields.toggle(!card);
        $cardNote.toggle(card);
    }

    // -- Trigger buttons

    $(document).on('click', '.tssg-record-payment-btn', function () {
        openFromTrigger($(this), 'manual');
    });

    $(document).on('click', '.tssg-accept-card-btn', function () {
        openFromTrigger($(this), 'card');
    });

    function openFromTrigger($btn, triggerMode) {
        open({
            invoiceId:  $btn.data('invoice-id') || '',
            balanceDue: $btn.data('balance-due') || '0',
            mode:       triggerMode,
        });
    }

    function resetForm() {
        $invoiceId.val('');
        $amount.val('');
        $reference.val('');
        $date.val('');
        $balanceHint.text('');
    }

    function submit(api) {
        var invoiceId = $invoiceId.val();
        var amount    = parseFloat($amount.val());

        if (!invoiceId) {
            api.feedback('Invoice ID is missing.', 'error');
            return;
        }
        if (!amount || amount <= 0) {
            api.feedback('Please enter a valid amount.', 'error');
            return;
        }

        if (mode === 'card') {
            submitCard(api, invoiceId, amount);
        } else {
            submitManual(api, invoiceId, amount);
        }
    }

    // Shared failure handler: message by failure kind, then restore
    // the mode-dependent chrome.
    function submitFail(api, fallback) {
        return function (res, textStatus) {
            var msg = textStatus === 'error'
                ? TSSGAjax.message(res, fallback)
                : 'Network error. Try again.';
            api.feedback(msg, 'error');
            api.busy(false);
            applyMode();
        };
    }

    function submitManual(api, invoiceId, amount) {
        api.busy('Recording...');

        TSSGAjax.post('tssg_invoice_record_payment', {
            invoice_id:     invoiceId,
            amount:         amount.toFixed(2),
            reference_note: $reference.val(),
            paid_at:        $date.val(),
        }, { silentFail: true })
            .done(function (d) {
                api.feedback(d.message || 'Payment recorded!', 'success');
                TSSGViewRefresh.refresh(
                    'tssg_invoice_view_refresh',
                    { invoice_id: invoiceId },
                    { silentFail: true }
                );
                setTimeout(modal.close, 1200);
            })
            .fail(submitFail(api, 'Failed to record payment.'));
    }

    // Card mode hands off to Stripe Checkout; the webhook records
    // the payment, so nothing refreshes here before navigation.
    function submitCard(api, invoiceId, amount) {
        api.busy('Starting checkout...');

        TSSGAjax.post('tssg_stripe_create_session', {
            invoice_id: invoiceId,
            amount:     amount.toFixed(2),
        }, { silentFail: true })
            .done(function (d) {
                if (d && d.url) {
                    api.busy('Redirecting...');
                    window.location.href = d.url;
                    return;
                }
                api.feedback('No checkout URL returned.', 'error');
                api.busy(false);
                applyMode();
            })
            .fail(submitFail(api, 'Failed to start checkout.'));
    }
});
