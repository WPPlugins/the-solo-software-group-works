// assets/js/admin/invoice.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Invoice edit page interactions.
 *
 * Handles:
 *   - Client picker (page reload on change for contact/proposal refresh)
 *   - Due date preset (delegated to TSSGDatePreset)
 *   - Live totals (delegated to TSSGTotals)
 *   - Proposal auto-import
 *   - Adjustment mode
 *   - Single receipt resend (sidebar)
 *   - Duplicate invoice
 *   - Turn on reminders and late fees, on an invoice that was brought
 *     in from another product and is held
 *   - Send notifier dropdown (delegated to TSSGNotifierDropdown)
 *
 * The money-state action buttons, payment history, activity, refund
 * banner, and totals payment rows are AJAX-refreshed regions
 * (TSSGViewRefresh). Triggers inside those regions are document-delegated,
 * and live totals are re-initialized on tssg:view-refreshed.
 *
 * Contact picker is delegated to contact-picker.js (auto-init).
 * Line item CRUD is delegated to line-items-core.js.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGSave, TSSGModal, TSSGFormat,
 *           TSSGDatePreset, TSSGTotals, TSSGNotifierDropdown,
 *           TSSGContactPicker, TSSGLineItems
 */

(function ($) {
    'use strict';

    if (!$('#tssg-invoice-actions-panel').length) return;

    // ======================================================================
    // CLIENT PICKER -- reload page on change (refreshes contacts + proposals)
    // ======================================================================

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || data.field !== 'client_id') return;
        TSSGDom.reloadPage();
    });

    // ======================================================================
    // DUE DATE PRESET
    // ======================================================================

    TSSGDatePreset.init({
        preset:       '#tssg-due-date-preset',
        target:       '[data-field="due_date"]',
        customWrap:   '#tssg-custom-due-date-wrap',
        hint:         '#tssg-due-date-hint',
        base:         '[data-field="issue_date"]',
        focusCustom:  true,
    });

    // A due date before the issue date is kept and said, never
    // refused. The line under the control follows the two dates as
    // they are saved: the preset writes the due date before either
    // save answers, so a preset that moves with the issue date never
    // shows it.
    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || $.inArray(data.field, ['issue_date', 'due_date']) === -1) return;

        var issue = $('[data-field="issue_date"]').val();
        var due   = $('[data-field="due_date"]').val();

        $('#tssg-due-date-warning').prop('hidden', !(issue && due && due < issue));
    });

    // ======================================================================
    // LIVE TOTALS RECOMPUTE (with extras: paid, deposit, credits, carried)
    //
    // Wrapped so it can re-run after a view refresh swaps the totals
    // payment rows (which hold #tssg-balance-due and the paid/credit
    // values recompute reads). TSSGTotals.init is idempotent.
    // ======================================================================

    function initTotals() {
        TSSGTotals.init({
            balanceTarget:   '#tssg-balance-due',
            computeBalance:  function (t) {
                var amountPaid     = TSSGFormat.parseCurrency($('#tssg-amount-paid').text());
                var depositApplied = TSSGFormat.parseCurrency($('#tssg-deposit-applied').text());
                // Only balance-restoring refunds net back in. The row
                // text is every refund issued, so read the reversal
                // subset the server rendered onto it.
                var refunded       = parseFloat(
                    $('#tssg-amount-refunded').attr('data-reopening')
                ) || 0;
                var credits        = 0;
                $('.tssg-totals-credit').each(function () {
                    // Credit amounts are positive; the parens are painted by
                    // CSS, so read the value from data-amount, not the text.
                    credits += parseFloat($(this).data('amount')) || 0;
                });
                // A balance a later invoice carries is asked for there
                // (the Carried row), so it comes off here as the server
                // takes it off.
                var carried        = parseFloat($('#tssg-carried-forward').attr('data-amount')) || 0;
                var balance        = Math.max(t.total - amountPaid + refunded - depositApplied - credits - carried, 0);

                // Credit drawn from this invoice that the money above the
                // total no longer covers is owed back here, as the server
                // counts it (INVOICES.md, Left short).
                var $due  = $('#tssg-balance-due');
                var drawn = parseFloat($due.attr('data-drawn')) || 0;
                if (drawn > 0) {
                    var received = parseFloat($due.attr('data-received')) || 0;
                    balance += Math.max(drawn - Math.max(received - (t.total - carried), 0), 0);
                }

                return balance;
            },
        });
    }

    initTotals();

    // Keep the money-action triggers' balance attribute in sync with the
    // live recompute. The payment modal reads the attribute at open, so
    // a preset, promo, or line item change between page load and Record
    // Payment cannot leave a stale figure.
    $(document).on('tssg:totals-recomputed', function (e, totals) {
        if (!totals || totals.balance === null || totals.balance === undefined) return;
        $('.tssg-record-payment-btn, .tssg-accept-card-btn')
            .attr('data-balance-due', totals.balance.toFixed(2));
    });

    // ======================================================================
    // PROPOSAL AUTO-IMPORT
    // ======================================================================

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || data.field !== 'proposal_id') return;

        var proposalId = parseInt(data.value, 10);
        if (!proposalId) return;

        var invoiceId = $('#model-id').val();
        if (!invoiceId) return;

        var hasItems = $('#tssg-line-items-section .tssg-line-item').length > 0;

        if (!hasItems) {
            doProposalImport(invoiceId, proposalId);
            return;
        }

        var label = $('[data-field="proposal_id"]').find('option:selected').text()
            || 'this proposal';

        TSSGAjax.confirmThen({
            title:        'Import Line Items',
            message:      'Replace current line items with items from ' + label + '?',
            confirmLabel: 'Replace',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            doProposalImport(invoiceId, proposalId);
        });
    });

    function doProposalImport(invoiceId, proposalId) {
        var $btn = $('#tssg-add-line-item');
        $btn.prop('disabled', true);

        TSSGAjax.post('tssg_invoice_line_item', {
            action_type: 'import',
            invoice_id:  invoiceId,
            proposal_id: proposalId,
        }, { errorTitle: 'Import Failed' })
            .done(function () { TSSGDom.reloadPage(); })
            .always(function () { $btn.prop('disabled', false); });
    }

    // ======================================================================
    // ADJUSTMENT MODE
    //
    // Markup lives in two Blade partials mounted at edit-page level:
    //   adjustment-bar.blade.php           the fixed sticky bar (#tssg-adj-bar)
    //   adjustment-checkbox-tpl.blade.php  the per-row checkbox <template>
    // JS toggles the bar's hidden attribute and clones the template per row.
    //
    // The Adjust trigger lives in the actions panel (a refreshed region),
    // so its click is document-delegated. The bar controls live in main
    // content and are bound directly.
    // ======================================================================

    var $adjBar = $('#tssg-adj-bar');
    var $cbTpl  = $('#tssg-adjust-checkbox-tpl');
    var originalTotal = 0;
    var amountPaidAdj = 0;

    $(document).on('click', '#tssg-adjust-invoice-btn', enterAdjustmentMode);

    if ($adjBar.length) {
        $adjBar.find('#tssg-adj-cancel').on('click', exitAdjustmentMode);
        $adjBar.find('#tssg-adj-apply').on('click', applyAdjustment);
        $adjBar.find('#tssg-adj-dismiss').on('click', exitAdjustmentMode);
    }

    function enterAdjustmentMode() {
        originalTotal = TSSGFormat.parseCurrency($('#tssg-total').text());
        // Net of refunds: the overpayment preview mirrors the server,
        // which measures against money actually in hand.
        amountPaidAdj = TSSGFormat.parseCurrency($('#tssg-amount-paid').text())
                      - TSSGFormat.parseCurrency($('#tssg-amount-refunded').text() || '0');

        $('#poststuff').addClass('is-adjusting');

        var tplHtml = $cbTpl.length ? $cbTpl[0].innerHTML : '';

        $('#tssg-line-items-section .tssg-line-item').each(function () {
            var $header = $(this).find('.tssg-line-item__header');
            if ($header.find('.tssg-adjust-checkbox').length) return;

            var $cb = $(tplHtml);
            $cb.find('.tssg-adjust-cb-input').val($(this).data('item-id'));
            $header.prepend($cb);
        });

        $adjBar.prop('hidden', false);

        updateAdjustmentCalc();

        var $lineSection = $('#tssg-line-items-section');
        if ($lineSection.length) {
            var offset = $lineSection.offset().top - 64;
            $('html, body').animate({ scrollTop: offset }, 400, function () {
                $('#tssg-line-items-section .tssg-line-item').addClass('tssg-adj-wiggle');
                setTimeout(function () {
                    $('.tssg-adj-wiggle').removeClass('tssg-adj-wiggle');
                }, 600);
            });
        }

        $('#tssg-adjust-invoice-btn').hide();
    }

    function exitAdjustmentMode() {
        $('#poststuff').removeClass('is-adjusting');
        $('.tssg-adjust-checkbox').remove();
        $adjBar.prop('hidden', true);
        $('#tssg-adjust-invoice-btn').show();
    }

    $(document).on('change', '.tssg-adjust-cb-input', updateAdjustmentCalc);

    function updateAdjustmentCalc() {
        if ($adjBar.prop('hidden')) return;

        var removedTotal = 0;
        var count = 0;

        $('.tssg-adjust-cb-input:checked').each(function () {
            count++;
            var $item = $(this).closest('.tssg-line-item');
            var val   = $item.find('.tssg-li-amount').val()
                     || $item.find('.tssg-line-item__amount-preview').text();
            removedTotal += TSSGFormat.parseCurrency(val);
        });

        removedTotal = Math.round(removedTotal * 100) / 100;

        var $summary  = $adjBar.find('#tssg-adj-summary');
        var $applyBtn = $adjBar.find('#tssg-adj-apply');

        if (count === 0) {
            $summary.text($summary.attr('data-default-text') || '');
            $applyBtn.text('Adjust').prop('disabled', true);
            return;
        }

        var newTotal    = Math.max(originalTotal - removedTotal, 0);
        var overpayment = Math.round(Math.max(amountPaidAdj - newTotal, 0) * 100) / 100;

        var parts = ['Removing ' + TSSGFormat.fmtCurrency(removedTotal)];
        if (overpayment > 0) {
            parts.push('Refund: ' + TSSGFormat.fmtCurrency(overpayment));
        } else {
            parts.push('New total: ' + TSSGFormat.fmtCurrency(newTotal));
        }

        $summary.html(parts.join('<span class="tssg-action-bar-sep"></span>'));
        $applyBtn.text('Adjust (' + count + ')').prop('disabled', false);
    }

    function applyAdjustment() {
        var invoiceId = $('#model-id').val();
        if (!invoiceId) return;

        var itemIds = [];
        $('.tssg-adjust-cb-input:checked').each(function () {
            itemIds.push($(this).val());
        });

        if (itemIds.length === 0) {
            TSSGModal.alert({
                title:   'No Items Selected',
                message: 'Please select at least one line item to remove.',
            });
            return;
        }

        var itemWord = itemIds.length === 1 ? 'item' : 'items';

        TSSGAjax.confirmThen({
            title:        'Adjust Invoice',
            message:      'Remove ' + itemIds.length + ' line ' + itemWord
                          + ' and adjust the invoice total? This cannot be undone.',
            confirmLabel: 'Remove and Adjust',
            confirmClass: 'tssg-modal-btn-danger',
        }, function () {
            submitAdjustment(invoiceId, itemIds);
        });
    }

    function submitAdjustment(invoiceId, itemIds) {
        postAdjustment(invoiceId, itemIds, {
            busyText:   'Processing...',
            errorTitle: 'Adjustment Failed',
            data:       { confirm_refund: '0' },
            done: function (d) {
                if (d.overpayment && d.overpayment > 0) {
                    showOverpaymentPrompt(invoiceId, d, itemIds);
                } else {
                    TSSGDom.reloadPage();
                }
            },
        });
    }

    // Shared POST for both adjustment passes; failure re-enables
    // the bar and recomputes the summary.
    function postAdjustment(invoiceId, itemIds, cfg) {
        var $applyBtn = $adjBar.find('#tssg-adj-apply');
        $applyBtn.prop('disabled', true).text(cfg.busyText);

        TSSGAjax.post('tssg_invoice_adjust', $.extend({
            invoice_id:     invoiceId,
            original_total: originalTotal.toFixed(2),
            item_ids:       itemIds,
        }, cfg.data), { errorTitle: cfg.errorTitle })
            .done(cfg.done)
            .fail(function () {
                $applyBtn.prop('disabled', false);
                updateAdjustmentCalc();
            });
    }

    function showOverpaymentPrompt(invoiceId, data, itemIds) {
        // The adjustment is already applied by the time this runs: the
        // server removed the items and recomputed before it reported the
        // credit on account. Keeping it, or closing the prompt, leaves
        // usable credit; only a refund is still a choice.
        var held = TSSGFormat.fmtCurrency(data.overpayment);
        var msg  = 'Invoice adjusted. Total changed from ' + data.old_total
                 + ' to ' + data.new_total + '. ' + data.reference + ' now holds '
                 + held + ' more than it asks for.';

        if (!(data.refundable > 0)) {
            TSSGModal.alert({
                title:   'Credit on Account After Adjustment',
                message: msg + ' It stays on the client\'s account as credit on account.',
                onClose: function () { TSSGDom.reloadPage(); },
            });
            return;
        }

        msg += ' Refund it, or keep it on the client\'s account to use on another invoice?';
        if (data.refundable < data.overpayment) {
            msg += ' The rest is deposit money: refund it on the deposit invoice.';
        }

        TSSGModal.confirm({
            title:        'Credit on Account After Adjustment',
            message:      msg,
            confirmLabel: 'Refund ' + TSSGFormat.fmtCurrency(data.refundable),
            cancelLabel:  'Keep on Account',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () {
                if (data.has_stripe) {
                    showStripeRefundChoice(invoiceId, itemIds);
                } else {
                    processAdjustmentRefund(invoiceId, false, itemIds);
                }
            },
            onCancel: function () { TSSGDom.reloadPage(); },
        });
    }

    function showStripeRefundChoice(invoiceId, itemIds) {
        TSSGModal.confirm({
            title:        'Refund Method',
            message:      'The original payment was made via Stripe. Refund through Stripe?',
            confirmLabel: 'Refund via Stripe',
            cancelLabel:  'Record Outside Stripe',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () { processAdjustmentRefund(invoiceId, false, itemIds); },
            onCancel:  function () { processAdjustmentRefund(invoiceId, true,  itemIds); },
        });
    }

    function processAdjustmentRefund(invoiceId, skipStripe, itemIds) {
        postAdjustment(invoiceId, itemIds, {
            busyText:   'Processing refund...',
            errorTitle: 'Refund Failed',
            data:       { confirm_refund: '1', skip_stripe: skipStripe ? '1' : '0' },
            done:       function () { TSSGDom.reloadPage(); },
        });
    }

    // ======================================================================
    // SINGLE RECEIPT RESEND (from Payment History sidebar)
    // ======================================================================

    $(document).on('click', '.tssg-resend-receipt-btn', function () {
        var $btn      = $(this);
        var receiptId = $btn.data('receipt-id');

        if (!receiptId || $btn.prop('disabled')) return;

        TSSGAjax.confirmThen({
            title:        'Resend Receipt',
            message:      'Resend this receipt to the client?',
            confirmLabel: 'Resend',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            $btn.prop('disabled', true);
            TSSGAjax.post('tssg_bulk_resend_receipt', { ids: [receiptId] })
                .done(function (d) {
                    // One receipt, so the answer is sent or it is not,
                    // and the server's reason says why not.
                    if (!d.sent) {
                        TSSGModal.alert({ title: 'Not sent', message: (d.reasons && d.reasons[0]) || d.message });
                        return;
                    }

                    TSSGModal.alert({ title: 'Sent', message: 'Receipt resent to client.' });
                    $(document).trigger('tssg:activity-refresh');
                })
                .always(function () { $btn.prop('disabled', false); });
        });
    });

    // ======================================================================
    // REMINDERS AND LATE FEES HELD
    //
    // The notice on an invoice the move brought in. Its one button
    // releases the hold; the region is redrawn without the notice.
    // Document-delegated: the notice lives in a refreshed region.
    // ======================================================================

    $(document).on('click', '[data-invoice-chase-release]', function () {
        var $btn      = $(this);
        var invoiceId = $btn.data('invoice-id');

        if (!invoiceId || $btn.prop('disabled')) return;

        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Turning on...');

        TSSGAjax.post('tssg_invoice_chase_release', { invoice_id: invoiceId })
            .done(function () {
                TSSGViewRefresh.refresh('tssg_invoice_view_refresh', { invoice_id: invoiceId }, { silentFail: true });
            })
            .fail(function () { $btn.prop('disabled', false).text('Turn on reminders and late fees'); });
    });

    // ======================================================================
    // DUPLICATE INVOICE
    //
    // Document-delegated: the button lives in the actions panel, which
    // is a refreshed region.
    // ======================================================================

    $(document).on('click', '#tssg-invoice-duplicate-btn', function () {
        var $btn      = $(this);
        var invoiceId = $btn.data('invoice-id');

        if (!invoiceId || $btn.prop('disabled')) return;

        TSSGAjax.confirmThen({
            title:        'Duplicate Invoice',
            message:      'Create a copy of this invoice? The duplicate will start as a draft with no client assigned.',
            confirmLabel: 'Duplicate',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () { doDuplicate($btn, invoiceId); });
    });

    function doDuplicate($btn, invoiceId) {
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Duplicating...');

        TSSGAjax.post('tssg_invoice_duplicate', { invoice_id: invoiceId })
            .done(function (d) { window.location.href = d.edit_url; })
            .fail(function () { $btn.prop('disabled', false).html(originalHtml); });
    }

    // ======================================================================
    // CANCEL INVOICE
    //
    // A sent invoice with nothing on it is called off. The server is
    // asked as the button is pressed and once the page's saves are in:
    // it answers with the confirm's sentence, or with the sentence that
    // says why this invoice cannot be cancelled and what to do instead,
    // which is shown as it is. The page reloads on the cancel: the
    // status, the lock and every panel change with it.
    //
    // Document-delegated: the button lives in a refreshed region.
    // ======================================================================

    $(document).on('click', '#tssg-invoice-cancel-btn', function () {
        var $btn      = $(this);
        var invoiceId = $btn.data('invoice-id');

        if (!invoiceId || $btn.prop('disabled')) return;

        function refused(res, textStatus) {
            $btn.prop('disabled', false);

            TSSGModal.alert({
                title:   'Cannot Cancel',
                message: textStatus === 'error'
                    ? TSSGAjax.message(res, 'This invoice could not be cancelled.')
                    : 'Network error. Try again.',
            });
        }

        function cancel() {
            $btn.prop('disabled', true);

            TSSGAjax.post('tssg_invoice_send', { action_type: 'cancel', invoice_id: invoiceId }, { silentFail: true })
                .done(TSSGDom.reloadPage)
                .fail(refused);
        }

        function ask() {
            TSSGAjax.post('tssg_invoice_send', { action_type: 'cancel_ask', invoice_id: invoiceId }, { silentFail: true })
                .done(function (d) {
                    $btn.prop('disabled', false);

                    TSSGAjax.confirmThen({
                        title:        'Cancel Invoice',
                        message:      d.ask,
                        confirmLabel: 'Cancel Invoice',
                        cancelLabel:  'Keep Invoice',
                        confirmClass: 'tssg-modal-btn-danger',
                    }, cancel);
                })
                .fail(refused);
        }

        $btn.prop('disabled', true);

        if (window.TSSGSave && typeof window.TSSGSave.whenIdle === 'function') {
            window.TSSGSave.whenIdle().always(ask);
        } else {
            ask();
        }
    });

    // ======================================================================
    // SEND NOTIFIER (invoice-context dropdown)
    //
    // The dropdown lives in the stable part of the actions panel, so this
    // runs once on load. Elements are queried inside so the binding targets
    // the rendered markup.
    // ======================================================================

    function initNotifier() {
        var $notifWrap = $('#tssg-invoice-notifier-wrap');
        if (!$notifWrap.length) return;

        TSSGNotifierDropdown.init({
            wrap:      $notifWrap,
            btn:       $('#tssg-invoice-notifier-btn'),
            dropdown:  $('#tssg-invoice-notifier-dropdown'),
            search:    $('#tssg-invoice-notifier-search'),
            list:      $('#tssg-invoice-notifier-dropdown'),
            optionSel: '.tssg-invoice-notifier-option',
            buildPayload: function () {
                return {
                    model_class: 'client',
                    model_id:    '0',
                    invoice_id:  $notifWrap.data('invoice-id'),
                };
            },
        });
    }

    initNotifier();

    // ======================================================================
    // RE-INIT AFTER A VIEW REFRESH
    //
    // Money operations refresh the sidebar/totals regions in place. The
    // swapped markup needs its stateful widgets rebound.
    // ======================================================================

    $(document).on('tssg:view-refreshed', function () {
        // The notifier dropdown sits in the stable part of the actions
        // panel (not a refreshed region), so only the totals payment rows
        // need re-initializing after a swap.
        initTotals();
    });

    // ======================================================================
    // LINE ITEMS (delegated to TSSGLineItems core)
    // ======================================================================

    if ($('#tssg-line-items-section').length) {
        TSSGLineItems.init('#tssg-line-items-section');
        // totals-core listens to tssg:line-item-changed already, no extra wiring needed
    }

})(jQuery);
