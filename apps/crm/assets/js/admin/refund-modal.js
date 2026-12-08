// assets/js/admin/refund-modal.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Issue Refund modal controller.
 *
 * Opens the refund modal from the "Issue Refund" button on the
 * invoice edit page. Also handles approve/deny actions for
 * pending client refund requests.
 *
 * Trigger button contract:
 *   class="tssg-issue-refund-btn"
 *   data-invoice-id="123"          (required)
 *   data-refundable="500.00"       (required, max refundable)
 *   data-has-stripe="1"            (optional, shows Stripe toggle)
 *   data-card-detail="Visa ending in 4242" (optional)
 *
 * Approve/deny banner buttons carry data-invoice-id for the
 * in-place refresh.
 *
 * On success: refreshes the invoice regions in place (status,
 * actions, payment history, activity, balance, pending banner).
 *
 * Requires: jQuery, TSSGAjax, TSSGViewRefresh, TSSGFormModal, TSSGModal, TSSGFormat
 */

jQuery(function ($) {
    'use strict';

    var $modal = $('#tssg-refund-modal');
    if (!$modal.length) return;

    var $invoiceId     = $('#tssg-refund-invoice-id');
    var $amount        = $('#tssg-refund-amount');
    var $reason        = $('#tssg-refund-reason');
    var $maxHint       = $('#tssg-refund-max-hint');
    var DISPOSITION    = 'input[name="tssg-refund-credit-disposition"]';
    var $stripeSection = $('#tssg-refund-stripe-section');
    var $skipStripe    = $('#tssg-refund-skip-stripe');
    var $methodLabel   = $('#tssg-refund-method-label');

    var modal = TSSGFormModal.bind({
        modal:       $modal,
        backdrop:    $('#tssg-refund-backdrop'),
        closeBtn:    $('#tssg-refund-close'),
        cancelBtn:   $('#tssg-refund-cancel'),
        submitBtn:   $('#tssg-refund-submit'),
        feedback:    $('#tssg-refund-feedback'),
        focusOnOpen: $amount,
        resetForm:   resetForm,
        onSubmit:    submit,
    });

    // -- Public API

    window.TSSGRefundModal = {
        open:  open,
        close: modal.close,
    };

    function open(opts) {
        opts = opts || {};
        modal.open();
        $invoiceId.val(opts.invoiceId || '');

        var max = parseFloat(opts.refundable) || 0;
        $amount.val(max > 0 ? max.toFixed(2) : '');
        $amount.attr('max', max.toFixed(2));
        $maxHint.text('Refundable: ' + TSSGFormat.fmtCurrency(max));

        if (opts.hasStripe) {
            $methodLabel.text('Original payment: ' + (opts.cardDetail || 'Stripe'));
            $stripeSection.show();
            $skipStripe.prop('checked', false);
        } else {
            $stripeSection.hide();
        }
    }

    // -- Trigger

    $(document).on('click', '.tssg-issue-refund-btn', function () {
        var $btn = $(this);
        open({
            invoiceId:  $btn.data('invoice-id') || '',
            refundable: $btn.data('refundable') || '0',
            hasStripe:  !!$btn.data('has-stripe'),
            cardDetail: $btn.data('card-detail') || '',
        });
    });

    function refreshInvoice(invoiceId) {
        TSSGViewRefresh.refresh(
            'tssg_invoice_view_refresh',
            { invoice_id: invoiceId },
            { silentFail: true }
        );
    }

    /**
     * Chosen disposition for credits applied to this invoice. Empty
     * when the invoice carries none, in which case the fieldset is not
     * rendered and the server has nothing to act on.
     */
    function creditDisposition() {
        return String($(DISPOSITION + ':checked').val() || '');
    }

    function resetForm() {
        $invoiceId.val('');
        $amount.val('');
        $reason.val('');
        $maxHint.text('');
        // The server-rendered recommendation is the reset state, so
        // restore it rather than clearing the group.
        $(DISPOSITION).each(function () {
            this.checked = this.defaultChecked;
        });
        $skipStripe.prop('checked', false);
        $stripeSection.hide();
    }

    function submit(api) {
        var invoiceId = $invoiceId.val();
        var amount    = parseFloat($amount.val());
        var reason    = String($reason.val() || '').trim();

        if (!invoiceId)         { api.feedback('Invoice ID is missing.', 'error'); return; }
        if (!amount || amount <= 0) { api.feedback('Please enter a valid refund amount.', 'error'); return; }

        api.busy('Processing...');

        TSSGAjax.post('tssg_invoice_issue_refund', {
            invoice_id:         invoiceId,
            amount:             amount.toFixed(2),
            reason:             reason,
            skip_stripe:        $skipStripe.is(':checked') ? '1' : '0',
            credit_disposition: creditDisposition(),
        }, { silentFail: true })
            .done(function (d) {
                api.feedback(d.message || 'Refund processed.', 'success');
                refreshInvoice(invoiceId);
                setTimeout(modal.close, 1200);
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Failed to process refund.')
                    : 'Network error. Try again.';
                api.feedback(msg, 'error');
                api.busy(false);
            });
    }

    // -- Approve / Deny pending refund requests
    //
    // Banner buttons (not a modal). Each carries data-invoice-id so the
    // page can refresh in place after the action; the pending banner
    // region clears itself on refresh. Both actions post through
    // TSSGAjax under RefundHandler's tssg_invoice_issue_refund nonce.

    $(document).on('click', '.tssg-approve-refund-btn', function () {
        var $btn       = $(this);
        var paymentId  = $btn.data('payment-id');
        var invoiceId  = $btn.data('invoice-id');
        var skipStripe = $btn.data('skip-stripe') ? '1' : '0';
        if (!paymentId) return;

        TSSGAjax.confirmThen({
            title:        'Approve Refund',
            message:      'Approve this refund request? This action cannot be undone.',
            confirmLabel: 'Approve',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Processing...');
            TSSGAjax.post('tssg_invoice_approve_refund', {
                payment_id:  paymentId,
                skip_stripe: skipStripe,
            }, { errorTitle: 'Approval Failed' })
                .done(function () { refreshInvoice(invoiceId); })
                .fail(function () { $btn.prop('disabled', false).text('Approve'); });
        });
    });

    $(document).on('click', '.tssg-deny-refund-btn', function () {
        var $btn      = $(this);
        var paymentId = $btn.data('payment-id');
        var invoiceId = $btn.data('invoice-id');
        if (!paymentId) return;

        // TODO: replace prompt() with a proper denial-reason modal partial.
        var reason = prompt('Reason for denying this refund request (optional):');
        if (reason === null) return;
        reason = reason.trim();

        TSSGAjax.confirmThen({
            title:        'Deny Refund',
            message:      'Deny this refund request? The client will be notified.',
            confirmLabel: 'Deny',
            confirmClass: 'tssg-modal-btn-danger',
        }, function () {
            window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Processing...');
            TSSGAjax.post('tssg_invoice_deny_refund', {
                payment_id:    paymentId,
                denial_reason: reason,
            }, { errorTitle: 'Denial Failed' })
                .done(function () { refreshInvoice(invoiceId); })
                .fail(function () { $btn.prop('disabled', false).text('Deny'); });
        });
    });
});
