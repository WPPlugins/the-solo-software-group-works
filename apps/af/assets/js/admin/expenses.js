// assets/js/admin/expenses.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Expenses module's screens: the Expenses page, the expense, bill
 * and trip editors and their modals.
 *
 * Handles:
 *   the Bills tab: the bulk bar's Pay, which reads the checked rows,
 *     refuses bills of more than one vendor or a bill nothing is owed
 *     on, and opens the payment modal for the rest
 *   the expense and bill editors' lines (x-tssg.document-lines over
 *     line-items-core.js): the category picker on a card the person
 *     added, the card's title from its category, the vendor's default
 *     category on every card without one the moment a vendor is saved,
 *     the total under the cards and the draft that promotes, read from
 *     each answer
 *   the expense editor: Paid by shows Paid from for a business
 *     account and the Undeposited Funds note while it is unset, and
 *     Team member for a team member's own money; the keep-as-typed
 *     row becomes the payee; a client fills the Job select and opens
 *     Billable and Markup
 *   a draft with details that is not finished: the banner, the Done
 *     prompt and Discard (the account page's mould), on the expense,
 *     bill and trip editors alike, and the Actions panel's Discard
 *     button, which opens the same prompt while the draft stands
 *   the Posting panel's Post now, and the request a counted document
 *     sends as its page is left, by whichever way, which posts what
 *     was saved once the page's saves are in
 *   the payment modal (TSSGBooksPayment), opened from a bill, from the
 *     vendor page and from the Bills tab's Pay: the vendor's open
 *     bills from the server and, for a team member's staff vendor,
 *     the expenses they fronted, filled in order up to the amount,
 *     the remainder said, and the record, asking first when the
 *     server answers that the date is after today
 *   the vendor credit modal and the void modal, for a bill, a payment
 *     or a credit
 *   the bill editor: the totals from each line answer, the region
 *     refresh after a payment, a credit, an Apply or a void and after
 *     a line answer that counts the bill or moves a counted bill's
 *     balance, which leaves the Tax field alone while a person is in
 *     it, the due date, which goes with the bill date and the
 *     vendor's terms until a person sets one, and Apply from the
 *     Payments and credits panel
 *   the trip editor: the rate in force on the date with the amount
 *     for the miles typed, read from the server as they change; Round
 *     trip, which doubles the figure in Total miles once and says each
 *     way; a client fills the Job select and opens Billable
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, TSSGFormModal, TSSGToast,
 * TSSGFormat, TSSGBooksDates; TSSGLineItems and TSSGSearchable on the
 * editors; TSSGViewRefresh on the bill editor
 */

(function ($, window) {
    'use strict';

    // -- Helpers

    function toast(message) {
        if (window.TSSGToast && message) window.TSSGToast.show({ message: message });
    }

    // The field a refusal points at: a searchable select's text box,
    // since the select itself is hidden behind it.
    function focusOn($select) {
        var $box = $select.closest('.searchable-wrap').find('.searchable-input');

        ($box.length ? $box : $select).trigger('focus');
    }

    function failMessage(res, textStatus, fallback) {
        return textStatus === 'error' ? window.TSSGAjax.message(res, fallback) : 'Network error. Try again.';
    }

    function money(value) {
        return window.TSSGFormat ? window.TSSGFormat.parseCurrency(value) : (parseFloat(value) || 0);
    }

    function fmt(amount) {
        return window.TSSGFormat ? window.TSSGFormat.fmtCurrency(amount) : amount.toFixed(2);
    }

    function cents(amount) {
        return Math.round(amount * 100);
    }

    // The question a date after today asks when the server answers 409
    // with confirm: future_date (books-dates.js, shared with the journal).
    function confirmFuture(noun, date, fn) {
        window.TSSGBooksDates.confirmFuture(noun, date, fn);
    }

    // The bill editor's totals region holds one field, Tax, and the
    // region is redrawn after every line answer on a counted bill. A
    // person who saved a line and went on to Tax was typing into a
    // field about to be replaced: the figure went, and the caret
    // with it. While the field has the focus, or holds a figure that
    // has not been sent, the field is held.
    var TOTALS_REGION = '#tssg-region-bill-totals';

    function taxHeld() {
        var $tax = $(TOTALS_REGION).find('[data-field="tax_amount"]');
        if (!$tax.length) return false;
        if (document.activeElement === $tax[0]) return true;

        var sent = $tax.data('original-value');

        return sent !== undefined && cents(money($tax.val())) !== cents(money(sent));
    }

    // The figures of a totals region that is not swapped, painted
    // from the markup the server sent for it.
    function paintTotals(html) {
        var $fresh = $('<div>').html(html);

        $.each(['subtotal', 'total', 'paid', 'credits', 'balance', 'balance-pinned'], function (i, part) {
            var $figure = $fresh.find('#tssg-bill-' + part);
            if ($figure.length) $('#tssg-bill-' + part).text($figure.text());
        });
    }

    // The bill's due date goes with its bill date and its vendor's
    // terms until a person sets one (Bill::dueDateFollows()), so the
    // server may move it on a save of either. known is the date the
    // server last gave the field or took from it. A refresh writes
    // the field only while it still holds that date, and only from
    // the latest answer asked for after the field's last save: an
    // older one read the bill before it. A field that has the focus
    // and holds a date is never written under the person: the date
    // waits, and goes in when the field is left as it was (a native
    // date picker would otherwise hand back the date it opened
    // with). An empty one is written at once: a person who has just
    // cleared the date is waiting for the terms to give it back, and
    // there is nothing in the field to write over.
    var dueState = { known: null, waiting: '', saves: 0, asks: 0 };

    function followDue(date, saves, ask) {
        var $due = $('input[data-field="due_date"]');
        if (!$due.length || !date || dueState.known === null) return;
        if (saves !== dueState.saves || ask !== dueState.asks) return;

        if (document.activeElement === $due[0] && String($due.val() || '') !== '') {
            dueState.waiting = date;
            return;
        }

        writeDue($due, date);
    }

    function writeDue($due, date) {
        dueState.waiting = '';
        if (String($due.val() || '') !== dueState.known) return;

        dueState.known = date;
        $due.val(date).data('original-value', date);
    }

    // The bill editor's regions, swapped in place after a payment, a
    // credit, an Apply or a void; the answer's fields reach the due
    // date and the header. The totals region is painted and not
    // swapped while its Tax field is held; the swap and the event are
    // TSSGViewRefresh's own, made here so the answer can be read
    // before the regions go in.
    function refreshBill() {
        var billId = $('#model-id').val();
        if (!billId || !$(TOTALS_REGION).length || !window.TSSGViewRefresh) return;

        var saves = dueState.saves;
        var ask   = ++dueState.asks;

        window.TSSGAjax.post('tssg_af_bill_view_refresh', { bill_id: billId }, { silentFail: true })
            .done(function (data) {
                var regions = $.extend({}, (data && data.regions) || {});

                if (regions[TOTALS_REGION] !== undefined && taxHeld()) {
                    paintTotals(regions[TOTALS_REGION]);
                    delete regions[TOTALS_REGION];
                }
                window.TSSGViewRefresh.swap(regions);
                $(document).trigger('tssg:view-refreshed', [data || {}]);

                var fields = (data && data.fields) || {};

                followDue(String(fields.due_date || ''), saves, ask);
                $(document).trigger('tssg:document-changed', [{ is_draft: fields.is_draft, title: fields.title }]);
            });
    }

    // -- The Bills tab: Pay

    $(function () {
        var $table   = $('#tssg-list-table');
        var $bulkBar = $('#bulk-actions-bar');
        var $pay     = $bulkBar.find('.bulk-btn-pay');
        if (!$table.length || !$pay.length) return;

        var OPEN = ['open', 'partial'];

        function checkedRows() {
            var rows = [];
            $table.find('#the-list input[type="checkbox"]:checked').each(function () {
                var $row = $(this).closest('tr');
                rows.push({
                    id:       String($(this).val() || $row.data('id')),
                    vendorId: String($row.data('vendor-id') || ''),
                    status:   String($row.data('status') || ''),
                });
            });
            return rows;
        }

        function refuse(message) {
            if (window.TSSGModal) {
                window.TSSGModal.alert({ title: 'Pay bills', message: message });
            } else {
                window.alert(message);
            }
        }

        $bulkBar.on('tssg:selection-changed', function () {
            var rows = checkedRows();
            $pay.find('.bulk-btn-label').text(rows.length > 1 ? 'Pay (' + rows.length + ')' : 'Pay');
        });

        $bulkBar.on('click', '.bulk-btn-pay', function () {
            var rows    = checkedRows();
            var vendors = [];
            var open    = true;

            if (!rows.length) return;

            rows.forEach(function (row) {
                if (vendors.indexOf(row.vendorId) === -1) vendors.push(row.vendorId);
                if (OPEN.indexOf(row.status) === -1) open = false;
            });

            if (vendors.length !== 1 || vendors[0] === '' || vendors[0] === '0') {
                refuse('Select bills from one vendor to pay them together.');
                return;
            }
            if (!open) {
                refuse('Select open bills to pay. A paid, void or unfinished bill takes no payment.');
                return;
            }
            if (!window.TSSGBooksPayment) return;

            window.TSSGBooksPayment.open({
                vendorId:   vendors[0],
                vendorName: String($table.find('#the-list input[type="checkbox"]:checked').first().closest('tr').find('.tssg-expense-name').text() || '').trim(),
                billIds:    rows.map(function (row) { return row.id; }),
                onRecorded: function () { $(document).trigger('tssg:list-refresh'); },
            });
        });
    });

    // -- The payment modal

    $(function () {
        var $modal = $('#tssg-books-payment');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $vendorName = $('#tssg-books-payment-vendor');
        var $amount     = $('#tssg-books-payment-amount');
        var $date       = $('#tssg-books-payment-date');
        var $method     = $('#tssg-books-payment-method');
        var $reference  = $('#tssg-books-payment-reference');
        var $account    = $('#tssg-books-payment-account');
        var $memo       = $('#tssg-books-payment-memo');
        var $bills      = $('#tssg-books-payment-bills');
        var $remainder  = $('#tssg-books-payment-remainder');
        var context     = {};
        var rows        = [];

        function note(text) {
            $bills.empty().append($('<p class="tssg-sidebar-empty-state"></p>').text(text));
        }

        function addRow(kind, id, text, balance) {
            var $input = $('<input type="text" inputmode="decimal" class="tssg-payment-bill-amount" placeholder="0.00" autocomplete="off">')
                .attr('data-item-id', id)
                .attr('data-kind', kind);
            $bills.append($('<label class="tssg-payment-bill"></label>').append($('<span class="tssg-payment-bill-name"></span>').text(text)).append($input));
            rows.push({ kind: kind, id: String(id), balance: money(balance), $input: $input, manual: false });
        }

        // The vendor's open bills, oldest first, the ones the opener
        // named ahead of the rest, then the expenses a team member
        // fronted (a staff vendor's), each with a figure to put on it.
        function drawItems(bills, expenses) {
            $bills.empty();
            rows = [];

            if (!bills.length && !expenses.length) {
                note(context.staff ? 'Nothing to pay back. The whole amount is kept for later.' : 'No open bills. The whole amount is kept for a later bill.');
                return;
            }

            var named = context.billIds || [];
            bills.sort(function (a, b) {
                return (named.indexOf(String(a.id)) === -1 ? 1 : 0) - (named.indexOf(String(b.id)) === -1 ? 1 : 0);
            });

            bills.forEach(function (bill) {
                addRow('bill', bill.id, bill.reference + (bill.due_label ? ', due ' + bill.due_label : '') + ', ' + bill.balance_label, bill.balance);
            });
            expenses.forEach(function (expense) {
                addRow('expense', expense.id, expense.reference + ', ' + expense.date_label + (expense.paid_to ? ', ' + expense.paid_to : '') + ', ' + expense.balance_label, expense.balance);
            });
        }

        // The amount spread over the bills in order; a figure the
        // person typed stays as typed.
        function allocate() {
            var left = cents(money($amount.val()));

            rows.forEach(function (row) {
                if (row.manual) left -= cents(money(row.$input.val()));
            });
            rows.forEach(function (row) {
                if (row.manual) return;
                var take = Math.max(0, Math.min(cents(row.balance), left));
                row.$input.val(take > 0 ? fmt(take / 100) : '');
                left -= take;
            });

            remainder();
        }

        function remainder() {
            var amount = cents(money($amount.val()));
            var used   = 0;
            rows.forEach(function (row) { used += cents(money(row.$input.val())); });

            var left = amount - used;
            if (amount <= 0 || left === 0) {
                $remainder.prop('hidden', true).removeClass('is-error');
            } else if (left > 0) {
                $remainder.text('Unapplied ' + fmt(left / 100) + ', kept for a later bill.').prop('hidden', false).removeClass('is-error');
            } else {
                $remainder.text('The bills take ' + fmt(-left / 100) + ' more than the amount.').prop('hidden', false).addClass('is-error');
            }
        }

        $amount.on('input', allocate);
        $amount.on('blur', function () {
            var value = money($(this).val());
            $(this).val(value > 0 ? fmt(value) : '');
        });
        $bills.on('input', '.tssg-payment-bill-amount', function () {
            var id   = String($(this).data('item-id'));
            var kind = String($(this).data('kind'));
            rows.forEach(function (row) { if (row.id === id && row.kind === kind) row.manual = true; });
            allocate();
        });
        $bills.on('blur', '.tssg-payment-bill-amount', function () {
            var value = money($(this).val());
            $(this).val(value > 0 ? fmt(value) : '');
        });

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-books-payment-backdrop'),
            closeBtn:    $('#tssg-books-payment-close'),
            cancelBtn:   $('#tssg-books-payment-cancel'),
            submitBtn:   $('#tssg-books-payment-submit'),
            feedback:    $('#tssg-books-payment-feedback'),
            focusOnOpen: $amount,
            resetForm:   function (extra) {
                context = $.extend({ vendorId: '', vendorName: '', billIds: [], amount: '', onRecorded: null, staff: false }, extra || {});
                rows    = [];

                $vendorName.text(context.vendorName || '');
                $amount.val(context.amount && money(context.amount) > 0 ? fmt(money(context.amount)) : '');
                $date.val($date.attr('data-today') || '').removeAttr('data-books-ok');
                $method.val($method.find('option').first().val());
                $reference.val('');
                $memo.val('');
                $remainder.prop('hidden', true);

                var last = String($modal.data('last-account') || '');
                if (last && $account.find('option[value="' + last + '"]').length) $account.val(last);
                if (window.TSSGSearchable) window.TSSGSearchable.refresh($account);

                if (window.TSSGBooksDates) window.TSSGBooksDates.paint($date[0]);

                if (!context.vendorId) {
                    note('Choose the vendor first.');
                    return;
                }

                note('Looking up the open bills...');
                window.TSSGAjax.post('tssg_af_payment_items', { vendor_id: context.vendorId }, { silentFail: true })
                    .done(function (d) {
                        if (!context.vendorName && d.vendor) $vendorName.text(d.vendor);
                        context.staff = !!d.staff;
                        drawItems(d.bills || [], d.expenses || []);

                        // Pay names bills: their balances are the amount.
                        if (!context.amount && context.billIds.length) {
                            var sum = 0;
                            rows.forEach(function (row) {
                                if (row.kind === 'bill' && context.billIds.indexOf(row.id) !== -1) sum += cents(row.balance);
                            });
                            if (sum > 0) $amount.val(fmt(sum / 100));
                        }
                        allocate();
                    })
                    .fail(function () { note("The vendor's bills could not be read."); });
            },
            onSubmit:    function (api) { send(api, false); },
        });

        function send(api, futureOk) {
            var amount = money($amount.val());

            if (!context.vendorId) {
                api.feedback('Choose the vendor first.', 'error');
                return;
            }
            if (!(amount > 0)) {
                api.feedback('Enter an amount above zero.', 'error');
                $amount.trigger('focus');
                return;
            }
            if (!$account.val()) {
                api.feedback('Choose the account it was paid from.', 'error');
                focusOn($account);
                return;
            }

            var allocations = [];
            var used        = 0;
            rows.forEach(function (row) {
                var value = money(row.$input.val());
                if (value > 0) {
                    allocations.push(row.kind === 'expense'
                        ? { expense_id: row.id, amount: value.toFixed(2) }
                        : { bill_id: row.id, amount: value.toFixed(2) });
                    used += cents(value);
                }
            });
            if (used > cents(amount)) {
                api.feedback('The bills take more than the amount. Lower one of them.', 'error');
                return;
            }

            api.busy('Recording...');
            window.TSSGAjax.post('tssg_af_payment_record', {
                vendor_id:         context.vendorId,
                paid_on:           $date.val(),
                amount:            amount.toFixed(2),
                method:            $method.val(),
                reference_note:    $reference.val(),
                paying_account_id: $account.val(),
                memo:              $memo.val(),
                allocations:       JSON.stringify(allocations),
                future_ok:         futureOk ? 1 : 0,
            }, { silentFail: true })
                .done(function (d) {
                    var onRecorded = context.onRecorded;
                    modal.close();
                    toast(d.message || 'Payment recorded.');
                    if (onRecorded) onRecorded(d);
                })
                .fail(function (res, textStatus) {
                    api.busy(false);
                    if (res && res.data && res.data.confirm === 'future_date' && !futureOk) {
                        confirmFuture('payment', $date.val(), function () { send(api, true); });
                        return;
                    }
                    api.feedback(failMessage(res, textStatus, 'The payment was not recorded.'), 'error');
                });
        }

        window.TSSGBooksPayment = { open: function (opts) { modal.open(opts); }, close: modal.close };

        // A bill's Record payment: that bill first, its balance the amount.
        $(document).on('click', '.tssg-bill-pay-btn', function () {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;
            modal.open({
                vendorId:   String($btn.data('vendor-id') || ''),
                vendorName: String($('select[data-field="vendor_id"] option:selected').text() || '').trim(),
                billIds:    [String($btn.data('bill-id') || '')],
                amount:     String($btn.data('balance') || ''),
                onRecorded: refreshBill,
            });
        });

        // The vendor page's Record payment: nothing preselected; the
        // page's panels and lists read again on the reload.
        $(document).on('click', '.tssg-vendor-pay-btn', function () {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;
            modal.open({
                vendorId:   String($btn.data('vendor-id') || ''),
                vendorName: String($('.tssg-context-title-text').first().text() || '').trim(),
                onRecorded: function () { window.location.reload(); },
            });
        });
    });

    // -- The vendor credit modal

    $(function () {
        var $modal = $('#tssg-books-credit');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $amount  = $('#tssg-books-credit-amount');
        var $date    = $('#tssg-books-credit-date');
        var $account = $('#tssg-books-credit-account');
        var $reason  = $('#tssg-books-credit-reason');
        var $balance = $('#tssg-books-credit-balance');
        var context  = {};

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-books-credit-backdrop'),
            closeBtn:    $('#tssg-books-credit-close'),
            cancelBtn:   $('#tssg-books-credit-cancel'),
            submitBtn:   $('#tssg-books-credit-submit'),
            feedback:    $('#tssg-books-credit-feedback'),
            focusOnOpen: $amount,
            resetForm:   function (extra) {
                context = $.extend({ balance: '' }, extra || {});
                $amount.val('');
                $date.val($date.attr('data-today') || '').removeAttr('data-books-ok');
                $reason.val('');

                // The bill's first category, as it stands now.
                var first = $('.tssg-document-line-category').first().val();
                if (first && $account.find('option[value="' + first + '"]').length) $account.val(first);
                if (window.TSSGSearchable) window.TSSGSearchable.refresh($account);
                $balance.text(money(context.balance) > 0 ? 'The bill\'s balance is ' + fmt(money(context.balance)) + '.' : '');
                if (window.TSSGBooksDates) window.TSSGBooksDates.paint($date[0]);
            },
            onSubmit:    function (api) { send(api, false); },
        });

        $amount.on('blur', function () {
            var value = money($(this).val());
            $(this).val(value > 0 ? fmt(value) : '');
        });

        function send(api, futureOk) {
            var amount = money($amount.val());

            if (!(amount > 0)) {
                api.feedback('Enter an amount above zero.', 'error');
                $amount.trigger('focus');
                return;
            }
            if (!$account.val()) {
                api.feedback('Choose the category the credit reduces.', 'error');
                focusOn($account);
                return;
            }

            api.busy('Issuing...');
            window.TSSGAjax.post('tssg_af_credit_issue', {
                bill_id:     $modal.data('bill-id'),
                credit_date: $date.val(),
                amount:      amount.toFixed(2),
                account_id:  $account.val(),
                reason:      $reason.val(),
                future_ok:   futureOk ? 1 : 0,
            }, { silentFail: true })
                .done(function (d) {
                    modal.close();
                    toast(d.message || 'Credit issued.');
                    refreshBill();
                })
                .fail(function (res, textStatus) {
                    api.busy(false);
                    if (res && res.data && res.data.confirm === 'future_date' && !futureOk) {
                        confirmFuture('credit', $date.val(), function () { send(api, true); });
                        return;
                    }
                    api.feedback(failMessage(res, textStatus, 'The credit was not issued.'), 'error');
                });
        }

        $(document).on('click', '.tssg-bill-credit-btn', function () {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;
            modal.open({ balance: String($btn.data('balance') || '') });
        });
    });

    // -- The void modal

    $(function () {
        var $modal = $('#tssg-books-void');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $title   = $('#tssg-books-void-title');
        var $message = $('#tssg-books-void-message');
        var $reason  = $('#tssg-books-void-reason');
        var context  = {};

        var ACTIONS = {
            bill:    ['tssg_af_bill_void', 'bill_id'],
            payment: ['tssg_af_payment_void', 'payment_id'],
            credit:  ['tssg_af_credit_void', 'credit_id'],
        };
        var WORDS = {
            bill:    'Reverses the bill in the books. Its number and its history stay.',
            payment: 'Reverses the payment in the books. The bills it paid open again.',
            credit:  'Reverses the credit in the books. Its amount goes back on the bill.',
        };

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-books-void-backdrop'),
            closeBtn:    $('#tssg-books-void-close'),
            cancelBtn:   $('#tssg-books-void-cancel'),
            submitBtn:   $('#tssg-books-void-submit'),
            feedback:    $('#tssg-books-void-feedback'),
            focusOnOpen: $reason,
            resetForm:   function (extra) {
                context = $.extend({ kind: 'bill', id: '', reference: '', onVoided: null }, extra || {});
                $title.text('Void ' + (context.reference || context.kind));
                $message.text(WORDS[context.kind] || '');
                $reason.val('');
            },
            onSubmit:    function (api) {
                var reason = String($reason.val() || '').trim();
                var spec   = ACTIONS[context.kind];
                if (!spec) return;
                if (!reason) {
                    api.feedback('Say why it is voided.', 'error');
                    $reason.trigger('focus');
                    return;
                }

                var payload = { reason: reason };
                payload[spec[1]] = context.id;

                api.busy('Voiding...');
                window.TSSGAjax.post(spec[0], payload, { silentFail: true })
                    .done(function (d) {
                        var onVoided = context.onVoided;
                        modal.close();
                        toast(d.message || 'Voided.');
                        if (onVoided) onVoided(d);
                    })
                    .fail(function (res, textStatus) {
                        api.feedback(failMessage(res, textStatus, 'It was not voided.'), 'error');
                        api.busy(false);
                    });
            },
        });

        // The bill page swaps its regions; any other page reads again.
        $(document).on('click', '.tssg-bill-void-btn', function () {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;
            modal.open({
                kind:      String($btn.data('kind') || 'bill'),
                id:        String($btn.data('id') || ''),
                reference: String($btn.data('reference') || ''),
                onVoided:  $('#tssg-region-bill-totals').length ? refreshBill : function () { window.location.reload(); },
            });
        });
    });

    // -- The bill editor

    $(function () {
        if (!$('#tssg-region-bill-totals').length) return;

        // The totals from each line answer, the pinned balance with
        // them. A line answer that counts the bill, or moves the
        // balance of one already counted, redraws the actions, the
        // status and the Related panel as a payment does: Record
        // payment and Vendor credit open the moment the bill is
        // counted, and the balance the payment modal starts from is
        // the one on the page. A draft that stays a draft asks nothing.
        var wasDraft = String($('#tssg-document-unfinished').data('draft')) === '1';

        $(document).on('tssg:document-changed', function (e, d) {
            if (!d || !d.totals) return;
            var t = d.totals;
            $('#tssg-bill-subtotal').text(t.subtotal_label || '');
            $('#tssg-bill-total').text(t.total_label || '');
            $('#tssg-bill-paid').text(t.paid_label || '');
            $('#tssg-bill-credits').text(t.credits_label || '');
            $('#tssg-bill-balance, #tssg-bill-balance-pinned').text(t.balance_label || '');

            var isDraft = d.is_draft !== false;
            if (!isDraft || isDraft !== wasDraft) refreshBill();
            wasDraft = isDraft;
        });

        // A due date before the bill date is kept and said, never
        // refused. The line under the Due date follows the two fields
        // as they change, and the due date a vendor's terms fill in.
        function sayDueBeforeBill() {
            var bill = String($('input[data-field="bill_date"]').val() || '');
            var due  = String($('input[data-field="due_date"]').val() || '');

            $('#tssg-bill-due-warning').prop('hidden', !(bill && due && due < bill));
        }

        $(document).on('change', 'input[data-field="bill_date"], input[data-field="due_date"]', sayDueBeforeBill);
        $(document).on('tssg:document-changed', sayDueBeforeBill);

        dueState.known = String($('input[data-field="due_date"]').val() || '');

        // A vendor chosen gives the due date from their terms, and the
        // date moved takes it along; the tax or the date moves the
        // totals and the state: each asks once. A due date saved is
        // what the server now holds, and one saved empty comes back
        // as the terms give it, so that asks too.
        $(document).on('tssg:field-saved', function (e, data) {
            if (!data || !data.$field || data.$field.data('li-field')) return;
            var field = String(data.$field.data('field') || '');

            if (field === 'due_date') {
                dueState.known   = String(data.value || '');
                dueState.waiting = '';
                dueState.saves++;
                if (dueState.known === '') refreshBill();
                return;
            }

            if (field === 'bill_date') offerRepeat(String(data.value || ''));
            if (field === 'vendor_id' || field === 'tax_amount' || field === 'bill_date') refreshBill();
        });

        // The date that waited while the field had the focus.
        $(document).on('blur', 'input[data-field="due_date"]', function () {
            if (!dueState.waiting) return;

            writeDue($(this), dueState.waiting);
            sayDueBeforeBill();
        });

        // A bill from before the Books start date does not repeat
        // (modules/setup.md 5), so the Repeat section is withheld on
        // one unless a repeat runs on it and is there to be stopped.
        // The page drew the section for the date it opened with; it
        // goes and comes back as a saved date crosses the start.
        function offerRepeat(date) {
            var $section = $('#tssg-recurring-section');
            var $switch  = $('#tssg-recurring-on');
            var start    = String($('input[data-field="bill_date"]').attr('data-books-start') || '');
            if (!$section.length || !$switch.length) return;

            $section.prop('hidden', start !== '' && date !== '' && date < start && !$switch.prop('checked'));
        }

        // Apply from the Payments and credits panel.
        $(document).on('click', '.tssg-bill-apply-btn', function () {
            var $btn    = $(this);
            var kind    = String($btn.data('kind') || '');
            var payload = { bill_id: $btn.data('bill-id') };
            var action;

            if (kind === 'payment') {
                action             = 'tssg_af_payment_apply';
                payload.payment_id = $btn.data('id');
                payload.amount     = $btn.data('amount');
            } else {
                action            = 'tssg_af_credit_apply';
                payload.credit_id = $btn.data('id');
            }

            $btn.prop('disabled', true);
            window.TSSGAjax.post(action, payload, { errorFallback: 'It was not applied.' })
                .done(function (d) {
                    toast(d.message || 'Applied.');
                    refreshBill();
                })
                .fail(function () { $btn.prop('disabled', false); });
        });
    });
    // -- The editors: the lines

    $(function () {
        var $section = $('#tssg-document-lines');
        if (!$section.length || !window.TSSGLineItems) return;

        window.TSSGLineItems.init('#tssg-document-lines');

        // A new document opens with one card: a blank line is pruned on
        // every read, so the page asks for it rather than the draft
        // carrying one. The card the page asks for is not focused: a
        // focused picker opens, and it would open over the header
        // fields before the person has reached the lines.
        var pageAdding = false;
        if (!$section.find('.tssg-line-item').length && $section.find('.tssg-btn-add-line-item').length) {
            pageAdding = true;
            $section.find('.tssg-btn-add-line-item').trigger('click');
        }

        function initRow($row) {
            if (!window.TSSGSearchable) return;
            $row.find('select[data-searchable]').each(function () {
                window.TSSGSearchable.init($(this));
            });
        }

        // The total under the cards: the server's figure when an
        // answer carries one, else the sum of the cards.
        function sumRows() {
            var total = 0;
            $section.find('.tssg-li-amount').each(function () {
                total += window.TSSGFormat ? window.TSSGFormat.parseCurrency($(this).val()) : (parseFloat($(this).val()) || 0);
            });
            return window.TSSGFormat ? window.TSSGFormat.fmtCurrency(total) : total.toFixed(2);
        }

        // The total, and the document's state for the banner; a card
        // added is not a detail saved, so it paints the total alone.
        function paint(d, announce) {
            var $total = $('#tssg-document-total-value');
            if ($total.length) $total.text(d && d.total !== undefined ? d.total : sumRows());
            if (d && announce !== false) $(document).trigger('tssg:document-changed', [d]);
        }

        $section.on('tssg:li-added', function (e, d, $row) {
            initRow($row);
            if (pageAdding) {
                pageAdding = false;
            } else {
                $row.find('.searchable-input').first().trigger('focus');
            }
            paint(d, false);
        });

        $section.on('tssg:li-saved', function (e, detail, $row, d) { paint(d); });
        $section.on('tssg:li-deleted tssg:li-reordered', function (e, d) { paint(d); });
        $section.on('tssg:li-restored', function () { paint(null); });

        // The card's title is its category. A pick of the person's own
        // ends the vendor's say over the card (the fill below).
        var filling = false;

        $section.on('change', '.tssg-document-line-category', function () {
            var $select = $(this);
            var text    = String($select.find('option:selected').text() || '').trim();
            $select.closest('.tssg-line-item').find('.tssg-line-item__title-preview').text($select.val() ? text : 'Pick a category');
            if (!filling) $select.removeAttr('data-auto-category');
        });

        // The vendor's default category (modules/vendors.md 4): the
        // moment a vendor is saved on the document, every card with no
        // category, and every card still on an earlier vendor's
        // default, takes this vendor's; a category the person picked
        // stays. The change saves the line as a pick would.
        function fillCategories(accountId) {
            var $cards = $section.find('.tssg-document-line-category').filter(function () {
                return !$(this).val() || $(this).attr('data-auto-category') === '1';
            });
            if (!$cards.length) return;

            filling = true;
            $cards.each(function () {
                var $select = $(this);
                if (!$select.find('option[value="' + accountId + '"]').length) return;
                if (String($select.val()) === String(accountId)) return;
                $select.val(String(accountId)).attr('data-auto-category', '1').trigger('change');
            });
            filling = false;
        }

        $(document).on('tssg:field-saved', function (e, data) {
            if (!data || !data.$field || data.$field.data('li-field')) return;
            if (String(data.$field.data('field') || '') !== 'vendor_id') return;

            var vendorId = String(data.$field.val() || '');
            if (!vendorId || vendorId === '0') return;

            window.TSSGAjax.post('tssg_af_vendor_default_category', { vendor_id: vendorId }, { silentFail: true })
                .done(function (d) {
                    if (d && d.account_id) fillCategories(d.account_id);
                });
        });

        // A bill line's Add job opens Client, Job, Billable and Markup;
        // a client chosen fills the Job select from the server.
        $section.on('click', '.tssg-document-line-job-link', function () {
            var $link = $(this);
            $link.prop('hidden', true).closest('.tssg-line-item__body').find('.tssg-document-line-job').prop('hidden', false);
        });

        $section.on('change', '.tssg-document-line-client', function () {
            var $client = $(this);
            var $job    = $client.closest('.tssg-document-line-job').find('.tssg-document-line-job-select');
            loadJobs($client.val(), $job);
        });
    });

    // The Job select under a Client field is books-party.js's, shared
    // with the journal editor's line cards.
    function loadJobs(clientRef, $job) {
        window.TSSGBooksParty.loadJobs(clientRef, $job);
    }

    // -- The expense editor

    $(function () {
        var $paidBy = $('input[data-field="paid_by"]');
        if (!$paidBy.length) return;

        var $paidFrom     = $('#tssg-expense-paid-from');
        var $paidByUser   = $('#tssg-expense-paid-by-user');
        var $paidFromSel  = $('select[data-field="paid_from_account_id"]');
        var $paidFromNote = $('#tssg-expense-paid-from-note');
        var $vendor       = $('select[data-field="vendor_id"]');
        var $payeeWrap    = $('#tssg-expense-payee');
        var $payee        = $('input[data-field="payee"]');
        var $client       = $('select[data-field="client_ref"]');
        var $job          = $('select[data-field="job_ref"]');
        var $billable     = $('#tssg-expense-billable');

        // Paid from for a business account, Team member for a team
        // member's own money, neither for the owner's.
        $(document).on('change', 'input[data-field="paid_by"]', function () {
            $paidFrom.prop('hidden', $(this).val() !== 'account');
            $paidByUser.prop('hidden', $(this).val() !== 'staff');
        });

        $paidFromSel.on('change', function () {
            $paidFromNote.prop('hidden', $(this).val() !== '');
        });

        // The keep-as-typed row: the typed name becomes the payee, and
        // the vendor, if one was chosen, is let go.
        $vendor.on('tssg:vendor-keep-as-typed', function (e, detail) {
            var text = detail && detail.text ? detail.text : '';
            if (!text) return;

            $payeeWrap.prop('hidden', false);
            $payee.val(text);
            $(document).trigger('tssg:force-save', [$payee]);

            if ($vendor.val()) {
                $vendor.val('').trigger('change');
            }
        });

        // A vendor chosen takes the payee's place.
        $vendor.on('change', function () {
            if (!$vendor.val()) return;
            if (String($payee.val() || '').trim() !== '') {
                $payee.val('');
                $(document).trigger('tssg:force-save', [$payee]);
            }
            $payeeWrap.prop('hidden', true);
        });

        // A client fills the Job select and opens Billable and Markup.
        $client.on('change', function () {
            loadJobs($client.val(), $job);
            $billable.prop('hidden', !$client.val() && !$job.val());
        });
    });

    // -- The trip editor

    $(function () {
        var $miles = $('input[data-field="miles"]');
        var $rate  = $('#tssg-trip-rate');
        if (!$miles.length || !$rate.length) return;

        var $date   = $('input[data-field="trip_date"]');
        var $round  = $('input[data-field="round_trip"]');
        var $each   = $('#tssg-trip-each-way');
        var $client = $('select[data-field="client_ref"]');
        var $job    = $('select[data-field="job_ref"]');
        var timer   = null;

        function oneDecimal(value) {
            return (Math.round(value * 10) / 10).toFixed(1);
        }

        // The rate in force on the date and, with miles, the amount:
        // "76.0¢ a mile on Nov 7, 2026: $31.92".
        function askRate() {
            var date = $date.val() || '';
            if (!date) return;

            window.TSSGAjax.post('tssg_af_mileage_rate', { date: date, miles: String($miles.val() || '').trim() }, { silentFail: true })
                .done(function (d) { $rate.text(d.label || '').removeClass('is-error'); })
                .fail(function (res, textStatus) {
                    $rate.text(failMessage(res, textStatus, 'The rate could not be read.')).addClass('is-error');
                });
        }

        // Round trip doubles the typed miles once; off halves them
        // back; the note says what each way was.
        function eachWay() {
            var miles = parseFloat($miles.val()) || 0;
            if ($round.is(':checked') && miles > 0) {
                $each.text(oneDecimal(miles / 2) + ' each way').prop('hidden', false);
            } else {
                $each.prop('hidden', true);
            }
        }

        $date.on('change', askRate);
        $miles.on('input', function () {
            eachWay();
            window.clearTimeout(timer);
            timer = window.setTimeout(askRate, 400);
        });

        $round.on('change', function () {
            var miles = parseFloat($miles.val()) || 0;
            if (miles > 0) {
                $miles.val(oneDecimal($round.is(':checked') ? miles * 2 : miles / 2));
                $(document).trigger('tssg:force-save', [$miles]);
            }
            eachWay();
            askRate();
        });

        // A client fills the Job select and opens Billable.
        $client.on('change', function () {
            loadJobs($client.val(), $job);
            $('#tssg-expense-billable').prop('hidden', !$client.val() && !$job.val());
        });

        eachWay();
    });

    // -- The Accounting tab: Mileage rates

    // Add a rate posts the year, the day it applies from and the cents
    // a mile through tssg_af_mileage_rate_save and redraws the rows
    // from the answer, the newest effective day first as the table
    // lists them; a refusal reads under the button.
    $(function () {
        var $section = $('#tssg-mileage-rates');
        if (!$section.length) return;

        var $body  = $('#tssg-mileage-rates-body');
        var $year  = $('#tssg-mileage-rate-year');
        var $from  = $('#tssg-mileage-rate-from');
        var $cents = $('#tssg-mileage-rate-cents');
        var $add   = $('#tssg-mileage-rate-add');
        var $feed  = $('#tssg-mileage-rate-feedback');

        function say(text, isError) {
            $feed.text(text || '').prop('hidden', !text).toggleClass('is-error', !!isError);
        }

        // A cell as the template draws it, with where it sits on a
        // phone's card (core's list cards).
        function cell(label, text, role) {
            return $('<td>').attr('data-label', label).addClass(role).text(text);
        }

        function redraw(rates) {
            $body.empty();
            if (!rates || !rates.length) {
                $body.append($('<tr class="no-items">').append($('<td class="no-results" colspan="4">').text('No rates yet. Add one below.')));
                return;
            }
            $.each(rates, function (i, rate) {
                $body.append($('<tr>').attr('data-rate-id', rate.id)
                    .append(cell('Tax year', rate.tax_year, 'column-primary'))
                    .append(cell('Applies from', rate.from_label, 'tssg-card-start'))
                    .append(cell('Cents a mile', rate.cents_label, 'tssg-card-aside text-right'))
                    .append(cell('Set by', rate.source_label, 'tssg-card-end')));
            });
        }

        $add.on('click', function () {
            var year  = String($year.val() || '').trim();
            var from  = $from.val() || '';
            var cents = String($cents.val() || '').trim();

            if (!year || !from || !cents) {
                say('Enter the year, the day it applies from and the cents a mile.', true);
                return;
            }

            $add.prop('disabled', true);
            say('');

            window.TSSGAjax.post('tssg_af_mileage_rate_save', { tax_year: year, effective_from: from, cents_per_mile: cents }, { silentFail: true })
                .done(function (d) {
                    redraw(d.rates || []);
                    $cents.val('');
                    say(d.message || 'Rate saved.', false);
                    if (window.TSSGToast) window.TSSGToast.show({ message: d.message || 'Rate saved.' });
                })
                .fail(function (res, textStatus) {
                    say(failMessage(res, textStatus, 'The rate was not saved.'), true);
                })
                .always(function () {
                    $add.prop('disabled', false);
                });
        });

        $cents.on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $add.trigger('click');
            }
        });
    });

    // -- The editors: a draft that is not finished

    // A new expense, bill or trip is a draft until it has what it
    // needs (the model's meetsMinimumCriteria). A detail saved before
    // then shows the banner; the save that finishes it clears the
    // banner and retitles the page with the reference it was given.
    // Done on a draft with details asks first, through header.js's
    // tssg:before-leave.
    $(function () {
        var $banner = $('#tssg-document-unfinished');
        var $modal  = $('#tssg-unnamed-modal');
        if (!$banner.length) return;

        var isDraft  = String($banner.data('draft')) === '1';
        var isReview = String($banner.data('review')) === '1';
        var oldTitle = String($('.tssg-context-title-text').first().text() || '').trim();

        // A copy a repeat holds for review is a draft on purpose: its
        // banner stays until Approve, and Done leaves without asking.
        if (isReview) return;

        // The page is registered as Edit; a draft reads New until it is
        // finished, as the header already does.
        if (isDraft) document.title = document.title.replace(/^Edit (expense|bill|trip)/, function (m, noun) { return 'New ' + noun; });

        function settle(title) {
            isDraft = false;
            $banner.prop('hidden', true);
            $('#tssg-document-actions-panel').prop('hidden', true);
            $('.tssg-document-discard-btn').closest('.tssg-action-item').prop('hidden', true);
            if (title) {
                $('.tssg-context-title-text').first().text(title);
                if (oldTitle) document.title = document.title.replace(oldTitle, title);
                document.title = document.title.replace(/^New (expense|bill|trip)/, function (m, noun) { return 'Edit ' + noun; });
            }
        }

        function take(d) {
            if (!isDraft || !d) return;
            if (d.is_draft === false) {
                settle(d.title || '');
                return;
            }
            $banner.prop('hidden', false);
        }

        $(document).on('tssg:document-changed', function (e, d) { take(d); });
        $(document).on('tssg:field-saved', function (e, data) {
            if (!data || !data.$field || data.$field.data('li-field')) return;
            take(data.responseData || {});
        });

        if (!$modal.length || !window.TSSGFormModal) return;

        var payload = {};
        payload[$modal.data('id-name') || 'id'] = $modal.data('model-id');

        var modal = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-unnamed-backdrop'),
            closeBtn:  $('#tssg-unnamed-close'),
            cancelBtn: $('#tssg-unnamed-name'),
            submitBtn: $('#tssg-unnamed-discard'),
            feedback:  $('#tssg-unnamed-feedback'),
            onSubmit:  function (api) {
                api.busy('Discarding...');
                window.TSSGAjax.post($modal.data('discard-action'), payload, { silentFail: true })
                    .done(function (d) {
                        if (d.url) window.location.href = d.url;
                    })
                    .fail(function (res, textStatus) {
                        api.feedback(textStatus === 'error' ? window.TSSGAjax.message(res, 'It was not discarded.') : 'Network error. Try again.', 'error');
                        api.busy(false);
                    });
            },
        });

        $(document).on('tssg:before-leave', '#tssg-header-done-btn, .tssg-context-back', function (e) {
            if (!isDraft || $banner.prop('hidden')) return;
            e.preventDefault();
            modal.open();
        });

        // The Actions panel's Discard, while the draft stands: the same
        // prompt, so a draft left by looking at a form is thrown away
        // on purpose rather than after a day (delegated, since the
        // bill's button lives in a region that is redrawn).
        $(document).on('click', '.tssg-document-discard-btn', function () {
            if (!isDraft) return;
            modal.open();
        });
    });

    // -- The editors: posting what was saved

    // What a person saves in an editor waits until they leave the
    // page, press Post now, or the hourly walk runs (DocumentPoster),
    // so a new expense writes one entry and an editing session one
    // correction. Post now posts at once and swaps the panel; a
    // refusal says why. Leaving is save-core's: the page hands it the
    // request to send once its saves are in (TSSGSave.onLeave), by
    // whichever way the person goes.
    $(function () {
        var $loaded = $('#tssg-posting-panel');
        if (!$loaded.length) return;

        // Counted once the document is no longer a draft; touched once
        // the person changed anything on this page, read from the
        // fields themselves since a value typed as the page goes is
        // saved with no answer; changes counts them, for Post now. The
        // panel redraws a moment after each save, so a person who
        // leaves sooner is read from these and not from a panel that
        // is still the old one.
        var counted = String($loaded.data('post-on-leave')) === '1';
        var touched = false;
        var changes = 0;

        function note(d) {
            touched = true;
            changes++;
            if (d && d.is_draft === false) counted = true;
        }

        $(document).on('input change', 'input, select, textarea', function () { note(null); });
        $(document).on('tssg:document-changed', function (e, d) { note(d); });
        $(document).on('tssg:field-saved', function (e, data) { note(data ? data.responseData : null); });

        function refuse(message) {
            if (window.TSSGModal) {
                window.TSSGModal.alert({ title: 'Post now', message: message });
            } else {
                toast(message);
            }
        }

        // The press takes focus from the field the person was in, whose
        // save is on its way: the post follows the page's saves, so it
        // posts what they wrote. Its answer settles the page only when
        // nothing changed while it was out.
        $(document).on('click', '.tssg-posting-post-now', function () {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;

            $btn.prop('disabled', true);

            function send() {
                var seen = changes;

                window.TSSGAjax.post(String($btn.data('post-action')), { model_id: $btn.data('model-id') }, { silentFail: true })
                    .done(function (d) {
                        if (d && d.html) $('#tssg-posting-panel').replaceWith(d.html);
                        if (changes === seen) touched = false;
                        toast(d && d.message ? d.message : 'Posted to the books.');
                    })
                    .fail(function (res, textStatus) {
                        $btn.prop('disabled', false);
                        refuse(failMessage(res, textStatus, 'It was not posted.'));
                    });
            }

            if (window.TSSGSave && typeof window.TSSGSave.whenIdle === 'function') {
                window.TSSGSave.whenIdle().always(send);
            } else {
                send();
            }
        });

        // A document the person may post, with something changed here
        // or a posting already waiting. A page that goes with its saves
        // still on their way cannot say whether they made the document
        // count, and the server may read this request before them, so
        // it asks for the post once they are in (settle). A post that
        // fails still leaves: the walk tries again and the panel says
        // why the next time the document opens.
        if (!window.TSSGSave || typeof window.TSSGSave.onLeave !== 'function') return;

        window.TSSGSave.onLeave(function (state) {
            var $panel = $('#tssg-posting-panel');
            var action = String($panel.data('post-action') || '');
            var idle   = !state || state.idle !== false;

            if (!action || (idle && !counted)) return null;
            if (!touched && String($panel.data('post-waiting')) !== '1') return null;

            var payload = { model_id: $panel.data('model-id') };
            if (!idle) payload.settle = 1;

            return { action: action, payload: payload };
        });
    });
})(jQuery, window);
