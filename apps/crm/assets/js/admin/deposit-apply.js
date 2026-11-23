// assets/js/admin/deposit-apply.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Apply Deposit modal on the invoice edit page (INVOICES.md, Deposit
 * Chain). Opened from .tssg-open-apply-deposit-btn; posts
 * tssg_invoice_apply_deposit. A deposit applied to another live invoice
 * moves, and a deposit larger than the balance leaves Credit on Account:
 * the server answers either with a 409 carrying confirm, the question
 * shows in the feedback line, the submit button names the answer, and
 * the next submit sends it. Picking another deposit asks again.
 *
 * On success the invoice regions refresh in place (the balance rows, the
 * actions, the related panel, the activity) and the modal closes. The
 * select survives refreshes; only its options are swapped.
 *
 * Requires: jQuery, TSSGAjax, TSSGFormModal, TSSGViewRefresh
 */

jQuery(function ($) {
    'use strict';

    var $select    = $('#tssg-apply-deposit-select');
    var $invoiceId = $('#tssg-apply-deposit-invoice-id');
    var $detail    = $('#tssg-apply-deposit-detail');
    var $submit    = $('#tssg-apply-deposit-submit');
    var label      = $.trim($submit.text());

    if (!$select.length) return;

    // The question the server asked last, and the answers given so far.
    var pending = '';
    var answers = { move: false, excess: false };

    var modal = window.TSSGFormModal.bind({
        modal:       $('#tssg-apply-deposit-modal'),
        backdrop:    $('#tssg-apply-deposit-backdrop'),
        closeBtn:    $('#tssg-apply-deposit-close'),
        cancelBtn:   $('#tssg-apply-deposit-cancel'),
        submitBtn:   $submit,
        feedback:    $('#tssg-apply-deposit-feedback'),
        focusOnOpen: $select,
        resetForm:   reset,
        onSubmit:    submit,
    });

    $(document).on('click', '.tssg-open-apply-deposit-btn', function () {
        modal.open();
    });

    $select.on('change', function () {
        var $opt   = $(this).find('option:selected');
        var linked = String($opt.data('linked') || '');

        forget();
        $submit.prop('disabled', !$(this).val());

        if (!$(this).val()) {
            $detail.prop('hidden', true).text('');
            return;
        }

        $detail.prop('hidden', false).text(linked
            ? 'Applied to ' + linked + ' now. Applying it here moves it.'
            : "Its total comes off this invoice's balance.");
    });

    // -- Questions

    function forget() {
        pending = '';
        answers = { move: false, excess: false };
        $submit.text(label);
    }

    function reset() {
        $select.val('');
        $detail.prop('hidden', true).text('');
        $submit.prop('disabled', true);
        forget();
    }

    // -- Submit

    function submit(api) {
        var depositId = $select.val();
        var invoiceId = $invoiceId.val();
        if (!depositId || !invoiceId) return;

        if (pending) {
            answers[pending] = true;
            pending = '';
        }

        api.busy('Applying...');

        window.TSSGAjax.post('tssg_invoice_apply_deposit', {
            invoice_id: invoiceId,
            deposit_id: depositId,
            move_ok:    answers.move ? 1 : 0,
            excess_ok:  answers.excess ? 1 : 0,
        }, { silentFail: true })
            .done(function (d) {
                api.feedback(d.message || 'Deposit applied.', 'success');
                window.TSSGViewRefresh.refresh(
                    'tssg_invoice_view_refresh',
                    { invoice_id: invoiceId },
                    { silentFail: true }
                );
                setTimeout(modal.close, 1200);
            })
            .fail(function (res, textStatus) {
                api.busy(false);

                var asked = res && res.data && res.data.confirm;
                if (asked === 'move' || asked === 'excess') {
                    pending = asked;
                    $submit.text(asked === 'move' ? 'Move Deposit' : label);
                    api.feedback(window.TSSGAjax.message(res, '') + (asked === 'move'
                        ? ' Select Move Deposit to move it.'
                        : ' Select Apply Deposit again to apply it.'), 'error');
                    return;
                }

                api.feedback(textStatus === 'error'
                    ? window.TSSGAjax.message(res, 'The deposit was not applied.')
                    : 'Network error. Try again.', 'error');
            });
    }
});
