// assets/js/admin/taxes.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Taxes module's screens (modules/taxes.md 4).
 *
 * Handles:
 *   the filing modal, on the Sales tax tab and the period page: Mark
 *     filed and Record payment open it on a period; it asks
 *     tssg_af_tax_period_preview for the figures, and again for a typed
 *     amount, which answers the difference line; it posts
 *     tssg_af_tax_period_file or tssg_af_tax_period_pay, a payment
 *     dated after today asked about first when the server answers 409
 *     (books-dates.js), and shows the sentence before the page reads
 *     again
 *   the period page: Undo payment, asked about first
 *     (tssg_af_tax_period_undo_payment), and Reopen through its modal,
 *     which takes the reason (tssg_af_tax_period_reopen)
 *   the rate page: Make default, Archive (asked about first) and
 *     Restore; a part's form for Add a part and Edit
 *     (tssg_af_tax_part_add, tssg_af_tax_part_save), Change percentage
 *     with its note for the chosen day (tssg_af_tax_part_change), End
 *     (tssg_af_tax_part_end) and Remove (tssg_af_tax_part_remove)
 *   the agency page: Archive (asked about first) and Restore
 *   the Taxes settings tab: Edit on a year's 1099 threshold opens
 *     its modal, filled from the row; Save posts
 *     tssg_af_1099_threshold_save and Use the shipped figure
 *     tssg_af_1099_threshold_clear
 *   the 1099s tab: Export for filing and the export of every
 *     contractor, each asked about first, since the file holds full
 *     tax IDs (the year select is core's x-tssg.show-select)
 *   the Rates tab: the search box, which narrows the rates and the
 *     agencies on the page as it is typed; the Live / Archived toggle,
 *     a GET form of radios
 *     submitted on change; the rate modal (tssg_af_tax_rate_create)
 *     and the agency modal (tssg_af_tax_agency_create), opened by the
 *     group heads' Add buttons, the header's Add New options and a
 *     visit that arrives on their fragments, the agency modal also
 *     over the rate modal from its New agency row, handing the new
 *     agency back to the select
 *   the Sales tax tab: the bulk bar's Mark filed, for the selected
 *     periods (tssg_af_tax_period_bulk; the server files the ones with
 *     nothing due and says which it left); Assign on the Not assigned
 *     panel (tssg_af_tax_assign), asked about first with what it is
 *     about to move; Set up sales tax on the empty tab
 *     (tssg_af_tax_setup)
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGFormModal, TSSGModal,
 * TSSGToast; the filing modal also TSSGBooksDates
 */

(function ($, window) {
    'use strict';

    // -- Helpers

    function toast(message) {
        if (window.TSSGToast && message) window.TSSGToast.show({ message: message });
    }

    function failMessage(res, textStatus, fallback) {
        return textStatus === 'error' ? window.TSSGAjax.message(res, fallback) : 'Network error. Try again.';
    }

    function alertFail(title, res, fallback) {
        var message = window.TSSGAjax.message(res, fallback);
        if (window.TSSGModal) {
            window.TSSGModal.alert({ title: title, message: message });
        } else {
            window.alert(message);
        }
    }

    function cents(value) {
        var n = parseFloat(String(value || '').replace(/[^0-9.-]/g, ''));
        return isNaN(n) ? 0 : Math.round(n * 100);
    }

    // Every action here changes figures the page drew on the server,
    // so the page reads again: after the sentence has had its moment
    // in a modal or a toast, or when the person closes an answer that
    // has to be read (what a bulk action or Assign left, and why).
    // A modal's record pickers are searchable selects. A script that
    // sets one's value or disables it says so, and one whose options
    // were replaced is built again (searchable-select.js, Set from
    // outside).
    function shown($select) {
        if (window.TSSGSearchable) window.TSSGSearchable.refresh($select);
    }

    function rebuilt($select) {
        if (window.TSSGSearchable && $select.is('[data-searchable]')) window.TSSGSearchable.init($select);
    }

    // The field a refusal points at: a searchable select's text box,
    // since the select itself is hidden behind it.
    function focusOn($select) {
        var $box = $select.closest('.searchable-wrap').find('.searchable-input');

        ($box.length ? $box : $select).trigger('focus');
    }

    function reloadSoon(delay) {
        window.setTimeout(function () { window.location.reload(); }, delay || 900);
    }

    function answerThenReload(title, message, mustRead) {
        if (mustRead && window.TSSGModal) {
            window.TSSGModal.alert({ title: title, message: message, onClose: function () { window.location.reload(); } });
            return;
        }
        toast(message);
        reloadSoon();
    }

    // -- The filing modal

    $(function () {
        var $modal = $('#tssg-tax-filing');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $title        = $('#tssg-tax-filing-title');
        var $period       = $('#tssg-tax-filing-period');
        var $figures      = $('#tssg-tax-filing-figures');
        var $filedOn      = $('#tssg-tax-filing-filed-on');
        var $confirmation = $('#tssg-tax-filing-confirmation');
        var $paidWrap     = $('#tssg-tax-filing-paid-wrap');
        var $paid         = $('#tssg-tax-filing-paid');
        var $payment      = $('#tssg-tax-filing-payment');
        var $account      = $('#tssg-tax-filing-account');
        var $paidOn       = $('#tssg-tax-filing-paid-on');
        var $amount       = $('#tssg-tax-filing-amount');
        var $diffWrap     = $('#tssg-tax-filing-difference');
        var $diffSentence = $('#tssg-tax-filing-difference-sentence');
        var $diffAccount  = $('#tssg-tax-filing-difference-account');
        var $method       = $('#tssg-tax-filing-method');
        var $reference    = $('#tssg-tax-filing-reference');
        var $submit       = $('#tssg-tax-filing-submit');
        var today         = String($modal.data('today') || '');

        // The period the modal is open on: 'file' marks it filed, with
        // the payment behind the switch; 'pay' records the payment of
        // one already filed.
        var context = { id: 0, mode: 'file', due: 0, loaded: false };

        function withPayment() {
            if (context.mode === 'pay') return true;
            return context.due > 0 && $paid.is(':checked');
        }

        function paint() {
            var paying = withPayment();
            $paidWrap.prop('hidden', context.mode === 'pay' || !(context.due > 0));
            $payment.prop('hidden', !paying);
            $title.text(context.mode === 'pay' ? 'Record payment' : 'Mark filed');
            $submit.text(context.mode === 'pay' ? 'Record payment' : (paying ? 'Mark filed and paid' : 'Mark filed'));
        }

        function row(label, value, extraClass) {
            return $('<div class="tssg-tax-figure">').addClass(extraClass || '')
                .append($('<dt>').text(label))
                .append($('<dd>').text(value));
        }

        function renderFigures(f) {
            $figures.empty();
            if (!f) return;

            $figures.append(row('Total sales', f.total_sales));
            $.each(f.parts || [], function (i, part) {
                $figures.append(row(part.name, 'Taxable sales ' + part.taxable + ', tax ' + part.collected, 'is-part'));
            });
            $figures.append(row('Collected', f.collected));
            $figures.append(row('Adjustments', f.adjustments));
            $figures.append(row('Carried forward', f.carried));
            $figures.append(row('Net due', f.net_due, 'is-total'));
        }

        function clearDifference() {
            $diffWrap.prop('hidden', true);
            $diffSentence.text('');
            $diffAccount.empty();
            rebuilt($diffAccount);
        }

        // The difference line is the server's: the sentence, the
        // accounts to count the rest as and the one to start on.
        function refreshDifference() {
            if (!context.loaded || !withPayment()) {
                clearDifference();
                return;
            }

            var typed = cents($amount.val());
            if (typed === context.due) {
                clearDifference();
                return;
            }

            window.TSSGAjax.post('tssg_af_tax_period_preview', {
                period_id: context.id,
                amount:    (typed / 100).toFixed(2),
            }, { silentFail: true }).done(function (d) {
                if (!d || !d.sentence) {
                    clearDifference();
                    return;
                }

                var kept = $diffAccount.val();
                $diffSentence.text(d.sentence);
                $diffAccount.empty().append($('<option>').val('').text('Choose an account'));
                $.each(d.accounts || [], function (i, account) {
                    $diffAccount.append($('<option>').val(String(account.id)).text(account.name));
                });
                $diffAccount.val(kept && $diffAccount.find('option[value="' + kept + '"]').length ? kept : (d.preselect ? String(d.preselect) : ''));
                rebuilt($diffAccount);
                $diffWrap.prop('hidden', false);
            });
        }

        function load(api) {
            var asked = context.id;

            window.TSSGAjax.post('tssg_af_tax_period_preview', { period_id: asked }, { silentFail: true })
                .done(function (d) {
                    // Closed, or opened on another period, before the answer came.
                    if (!modal.isOpen() || context.id !== asked) return;

                    context.due    = cents(d.due);
                    context.loaded = true;

                    $period.text(d.period || '');
                    renderFigures(d.figures);
                    $amount.val((context.due / 100).toFixed(2));

                    if (context.mode === 'pay') {
                        $filedOn.val(d.filed_on || '').prop('disabled', true);
                        $confirmation.val(d.confirmation || '').prop('disabled', true);
                    } else {
                        $filedOn.attr('min', d.ended_on || '').prop('disabled', false);
                        $confirmation.prop('disabled', false);
                    }

                    paint();
                    $submit.prop('disabled', false);
                })
                .fail(function (res, textStatus) {
                    if (!modal.isOpen() || context.id !== asked) return;
                    api.feedback(failMessage(res, textStatus, 'The period did not load.'), 'error');
                });
        }

        var modal = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-tax-filing-backdrop'),
            closeBtn:  $('#tssg-tax-filing-close'),
            cancelBtn: $('#tssg-tax-filing-cancel'),
            submitBtn: $submit,
            feedback:  $('#tssg-tax-filing-feedback'),
            resetForm: function (extra) {
                context = $.extend({ id: 0, mode: 'file', due: 0, loaded: false }, extra || {});

                $period.text('');
                $figures.empty();
                $filedOn.val(today).prop('disabled', false);
                $confirmation.val('').prop('disabled', false);
                $paid.prop('checked', true);
                $account.val(String($modal.data('last-account') || 0));
                if ($account.val() === null) $account.val('0');
                shown($account);
                $paidOn.val(today).trigger('change');
                $amount.val('');
                $method.val('');
                $reference.val('');
                clearDifference();
                $submit.prop('disabled', true);
                paint();
            },
            onSubmit: function (api) { send(api, false); },
        });

        // The modal opens empty on its period and fills from the
        // server's figures; Mark filed waits for them.
        function open(extra) {
            modal.open(extra);
            if (context.id) load(modal);
        }

        function send(api, futureOk) {
            var paying  = withPayment();
            var payload = { period_id: context.id, future_ok: futureOk ? 1 : 0 };

            if (context.mode !== 'pay') {
                if (!$filedOn.val()) {
                    api.feedback('Choose the day you filed.', 'error');
                    $filedOn.trigger('focus');
                    return;
                }
                payload.filed_on     = $filedOn.val();
                payload.confirmation = String($confirmation.val() || '').trim();
                payload.with_payment = paying ? 1 : 0;
            }

            if (paying) {
                if (!(cents($amount.val()) > 0)) {
                    api.feedback('Enter the amount you paid.', 'error');
                    $amount.trigger('focus');
                    return;
                }
                if (!$diffWrap.prop('hidden') && !$diffAccount.val()) {
                    api.feedback('Choose the account the rest is counted as.', 'error');
                    focusOn($diffAccount);
                    return;
                }

                payload.paid_on               = $paidOn.val();
                payload.amount                = (cents($amount.val()) / 100).toFixed(2);
                payload.paid_from_account_id  = $account.val() || 0;
                payload.method                = $method.val() || '';
                payload.reference             = String($reference.val() || '').trim();
                payload.difference_account_id = $diffWrap.prop('hidden') ? 0 : ($diffAccount.val() || 0);
            }

            api.busy(context.mode === 'pay' ? 'Recording...' : 'Filing...');
            window.TSSGAjax.post(context.mode === 'pay' ? 'tssg_af_tax_period_pay' : 'tssg_af_tax_period_file', payload, { silentFail: true })
                .done(function (d) {
                    api.feedback((d && d.message) || 'Done.', 'success');
                    reloadSoon();
                })
                .fail(function (res, textStatus) {
                    // busy(false) puts back the label the button was
                    // bound with; paint() writes the one for this mode.
                    api.busy(false);
                    paint();
                    if (res && res.data && res.data.confirm === 'future_date' && !futureOk && window.TSSGBooksDates) {
                        window.TSSGBooksDates.confirmFuture('payment', $paidOn.val(), function () { send(api, true); });
                        return;
                    }
                    api.feedback(failMessage(res, textStatus, 'That did not go through.'), 'error');
                });
        }

        $paid.on('change', function () {
            paint();
            refreshDifference();
        });

        $amount.on('change', refreshDifference);

        // Mark filed and Record payment, on a row or the period page.
        $(document).on('click', '.tssg-tax-file-btn', function () {
            open({ id: parseInt($(this).data('period-id'), 10) || 0, mode: $(this).data('mode') === 'pay' ? 'pay' : 'file' });
        });
    });

    // -- The Sales tax tab: the bulk bar's Mark filed

    $(function () {
        var $page = $('.tssg-taxes-sales');
        if (!$page.length) return;

        var $table   = $('#tssg-list-table');
        var $bulkBar = $('#bulk-actions-bar');

        $bulkBar.on('click', '.bulk-btn-tax-file', function () {
            var $btn = $(this);
            var ids  = [];

            $table.find('#the-list input[type="checkbox"][name="period_ids[]"]:checked').each(function () {
                var id = parseInt($(this).val(), 10);
                if (id) ids.push(id);
            });
            if (!ids.length || $btn.prop('disabled')) return;

            window.TSSGAjax.confirmThen({
                title:        'Mark filed',
                message:      'Mark the selected periods filed today? Only a period with nothing due is filed this way; one that owes tax is filed from its own row, with its payment.',
                confirmLabel: 'Mark filed',
            }, function () {
                $btn.prop('disabled', true);
                window.TSSGAjax.post('tssg_af_tax_period_bulk', { ids: ids }, { silentFail: true })
                    .done(function (d) {
                        answerThenReload('Mark filed', (d && d.message) || 'Done.', !!(d && d.refused > 0));
                    })
                    .fail(function (res) {
                        alertFail('Mark filed', res, 'The periods were not marked filed.');
                        $btn.prop('disabled', false);
                    });
            });
        });

        // -- The periods with nothing due, in one step

        // The line above the list names the ended periods that hold
        // nothing; its button is the bulk bar's Mark filed over
        // exactly those, asked about first.
        $('#tssg-tax-nothing-due-btn').on('click', function () {
            var $btn = $(this);
            var ids  = String($('#tssg-tax-nothing-due').data('ids') || '').split(',').map(function (id) { return parseInt(id, 10); }).filter(Boolean);
            if (!ids.length) return;

            window.TSSGAjax.confirmThen({
                title:        'Mark filed',
                message:      'Mark ' + ids.length + ' periods with nothing due filed today? Each is dated the later of today and the day it ended. A period can be reopened from its page.',
                confirmLabel: 'Mark filed',
            }, function () {
                $btn.prop('disabled', true);
                window.TSSGAjax.post('tssg_af_tax_period_bulk', { ids: ids }, { silentFail: true })
                    .done(function (d) {
                        answerThenReload('Mark filed', (d && d.message) || 'Done.', !!(d && d.refused > 0));
                    })
                    .fail(function (res) {
                        alertFail('Mark filed', res, 'The periods were not marked filed.');
                        $btn.prop('disabled', false);
                    });
            });
        });

        // -- Not assigned: Assign

        // Assign posts every ready invoice again, a reversal and a new
        // entry each, so it asks first with the server's own sentence:
        // how many invoices, how much tax, to which agencies.
        $('#tssg-tax-assign').on('click', function () {
            var $btn      = $(this);
            var $feedback = $('#tssg-tax-assign-feedback');

            window.TSSGAjax.confirmThen({
                title:        'Assign',
                message:      String($btn.data('ask') || 'Post each ready invoice again, so its sales tax moves to the agency its rate names?'),
                confirmLabel: 'Assign',
            }, function () {
                $btn.prop('disabled', true);
                $feedback.text('Assigning...');
                window.TSSGAjax.post('tssg_af_tax_assign', {}, { silentFail: true })
                    .done(function (d) {
                        $feedback.text('');
                        answerThenReload('Assign', (d && d.message) || 'Assigned.', !!(d && ((d.left && d.left.length) || d.more)));
                    })
                    .fail(function (res, textStatus) {
                        $feedback.text(failMessage(res, textStatus, 'Nothing was assigned.'));
                        $btn.prop('disabled', false);
                    });
            });
        });
    });

    // -- The period page: Undo payment and Reopen

    $(function () {
        $('#tssg-tax-undo-payment').on('click', function () {
            var $btn = $(this);

            window.TSSGAjax.confirmThen({
                title:        'Undo payment',
                message:      'Undo this payment? Its entry is reversed and the period reads Filed again, ready for the payment to be recorded over.',
                confirmLabel: 'Undo payment',
            }, function () {
                $btn.prop('disabled', true);
                window.TSSGAjax.post('tssg_af_tax_period_undo_payment', { period_id: $btn.data('period-id') }, { silentFail: true })
                    .done(function (d) {
                        answerThenReload('Undo payment', (d && d.message) || 'Payment undone.', false);
                    })
                    .fail(function (res) {
                        alertFail('Undo payment', res, 'The payment was not undone.');
                        $btn.prop('disabled', false);
                    });
            });
        });

        var $modal = $('#tssg-tax-reopen-modal');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $reason = $('#tssg-tax-reopen-reason');

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-tax-reopen-backdrop'),
            closeBtn:    $('#tssg-tax-reopen-close'),
            cancelBtn:   $('#tssg-tax-reopen-cancel'),
            submitBtn:   $('#tssg-tax-reopen-submit'),
            feedback:    $('#tssg-tax-reopen-feedback'),
            focusOnOpen: $reason,
            resetForm:   function () { $reason.val(''); },
            onSubmit:    function (api) {
                var reason = String($reason.val() || '').trim();
                if (reason === '') {
                    api.feedback('Say why the period is reopened.', 'error');
                    $reason.trigger('focus');
                    return;
                }

                api.busy('Reopening...');
                window.TSSGAjax.post('tssg_af_tax_period_reopen', { period_id: $modal.data('period-id'), reason: reason }, { silentFail: true })
                    .done(function (d) {
                        api.feedback((d && d.message) || 'Period reopened.', 'success');
                        reloadSoon();
                    })
                    .fail(function (res, textStatus) {
                        api.busy(false);
                        api.feedback(failMessage(res, textStatus, 'The period was not reopened.'), 'error');
                    });
            },
        });

        $('#tssg-tax-reopen-open').on('click', function () { modal.open(); });
    });

    // -- The 1099s tab: the export

    // The file is the one place a full tax ID leaves Books, so the
    // person is told before it downloads. The link's address is the
    // stream's own, signed for the session; a click without script
    // follows it as it stands.
    $(document).on('click', '#tssg-taxes-1099-export, #tssg-taxes-1099-export-all', function (e) {
        var href = $(this).attr('href');
        if (!href || !window.TSSGAjax || !window.TSSGAjax.confirmThen) return;

        e.preventDefault();
        window.TSSGAjax.confirmThen({
            title:        'Export for filing',
            message:      'This file holds each contractor\'s full tax ID. Keep it somewhere safe and delete it once the forms are filed. The export is noted on each vendor\'s activity.',
            confirmLabel: 'Export',
        }, function () {
            window.location.href = href;
        });
    });

    // -- The Rates tab

    // The Live / Archived toggle is a GET form of two radios: a pick
    // reloads the tab on the other view (the chart's toggle).
    $(document).on('change', '.tssg-taxes-view input[type="radio"]', function () {
        $(this).closest('form').trigger('submit');
    });

    // The search. Both groups are on the page whole, so the box
    // narrows their rows in place: every word typed has to be in a
    // row's data-search. Each group's count, its "no match" line and
    // the line under the toggle follow, and the clear button and
    // Escape empty the box, as on every list.
    $(function () {
        var $page = $('.tssg-taxes-rates');
        if (!$page.length) return;

        var $input = $page.find('#paginated-search-input');
        var $count = $('#tssg-taxes-rates-count');
        if (!$input.length) return;

        function noun(n, one, many) {
            return n === 1 ? one : many;
        }

        // A group's rows narrowed to the words; answers how many show.
        function narrow($group, words) {
            var $rows = $group.find('tbody tr[data-search]');
            var shown = 0;

            $rows.each(function () {
                var hay   = String($(this).attr('data-search') || '');
                var match = words.every(function (word) { return hay.indexOf(word) !== -1; });
                $(this).prop('hidden', !match);
                if (match) shown++;
            });

            var total = $rows.length;
            $group.find('.tssg-ledger-group-count').text(words.length ? '(' + shown + ' of ' + total + ')' : '(' + total + ')');
            $group.find('.tssg-list-table-wrapper').prop('hidden', total > 0 && shown === 0);
            $group.find('.tssg-taxes-no-match').prop('hidden', !(total > 0 && shown === 0));

            return shown;
        }

        function apply() {
            var term  = String($input.val() || '').trim();
            var words = term.toLowerCase().split(/\s+/).filter(Boolean);
            var rates    = narrow($('#tssg-taxes-group-rates'), words);
            var agencies = narrow($('#tssg-taxes-group-agencies'), words);
            var allRates    = parseInt($count.data('rates'), 10) || 0;
            var allAgencies = parseInt($count.data('agencies'), 10) || 0;

            $count.empty().append('Showing ');
            if (words.length) {
                $count.append($('<strong>').text(rates), ' of ', $('<strong>').text(allRates), ' ' + noun(allRates, 'rate', 'rates') + ' and ')
                    .append($('<strong>').text(agencies), ' of ', $('<strong>').text(allAgencies), ' ' + noun(allAgencies, 'agency', 'agencies'))
                    .append(document.createTextNode(' for "' + term + '"'));
            } else {
                $count.append($('<strong>').text(allRates), ' ' + noun(allRates, 'rate', 'rates') + ' and ')
                    .append($('<strong>').text(allAgencies), ' ' + noun(allAgencies, 'agency', 'agencies'));
            }

            var $wrap  = $input.closest('.search-input-wrapper');
            var $clear = $wrap.find('.search-clear-icon');
            if (term !== '' && !$clear.length) {
                $wrap.append('<button type="button" class="search-clear-icon" title="Clear search (ESC)">&times;</button>');
            } else if (term === '') {
                $clear.remove();
            }
        }

        function clear() {
            $input.val('');
            apply();
            $input.trigger('focus');
        }

        $input.on('input', apply);
        $input.on('keydown', function (e) {
            if (e.key === 'Escape' && $input.val() !== '') {
                e.preventDefault();
                clear();
            }
        });
        $page.on('click', '.search-clear-icon', clear);

        // A browser that kept the box's text across a reload.
        if ($input.val() !== '') apply();
    });

    $(function () {
        var $agencyModal = $('#tssg-tax-agency-modal');
        var $rateModal   = $('#tssg-tax-rate-modal');
        if (!$agencyModal.length || !$rateModal.length || !window.TSSGFormModal) return;

        // -- The agency modal. Bound first, so Escape closes it before
        //    the rate modal it may be sitting over.

        var $agencyName    = $('#tssg-tax-agency-name');
        var $agencyCadence = $('#tssg-tax-agency-cadence');
        var $agencyDueDay  = $('#tssg-tax-agency-due-day');

        // Set when the rate modal opened this one: it takes the new
        // agency in place of the reload.
        var handBack = null;

        var agencyModal = window.TSSGFormModal.bind({
            modal:       $agencyModal,
            backdrop:    $('#tssg-tax-agency-backdrop'),
            closeBtn:    $('#tssg-tax-agency-close'),
            cancelBtn:   $('#tssg-tax-agency-cancel'),
            submitBtn:   $('#tssg-tax-agency-submit'),
            feedback:    $('#tssg-tax-agency-feedback'),
            focusOnOpen: $agencyName,
            resetForm:   function (extra) {
                handBack = (extra && extra.handBack) || null;
                $agencyName.val('');
                $agencyCadence.val('quarterly');
                $agencyDueDay.val('20');
            },
            onSubmit:    function (api) {
                if (String($agencyName.val() || '').trim() === '') {
                    api.feedback('Give the agency a name.', 'error');
                    $agencyName.trigger('focus');
                    return;
                }

                api.busy('Adding...');
                window.TSSGAjax.post('tssg_af_tax_agency_create', {
                    name:    String($agencyName.val() || '').trim(),
                    cadence: $agencyCadence.val(),
                    due_day: $agencyDueDay.val(),
                }, { silentFail: true })
                    .done(function (d) {
                        if (handBack) {
                            var take = handBack;
                            agencyModal.close();
                            take(d);
                            return;
                        }
                        api.feedback((d && d.message) || 'Agency added.', 'success');
                        reloadSoon();
                    })
                    .fail(function (res, textStatus) {
                        api.busy(false);
                        api.feedback(failMessage(res, textStatus, 'The agency was not added.'), 'error');
                    });
            },
        });

        // -- The rate modal

        var $rateName    = $('#tssg-tax-rate-name');
        var $ratePercent = $('#tssg-tax-rate-percent');
        var $rateAgency  = $('#tssg-tax-rate-agency');
        var $rateFrom    = $('#tssg-tax-rate-from');

        // An agency made from here stays on the tab after the rate
        // modal closes, so the tab reads again even without a rate.
        var madeAgency = false;

        function agencies() {
            return $rateAgency.find('option').filter(function () { return this.value !== ''; });
        }

        // What the select opens on: the one agency there is; nothing
        // while there are several, so a rate is never paid to the
        // first agency in the list by oversight, and nothing while
        // there is none.
        function firstAgency() {
            var $real = agencies();

            return $real.length === 1 ? $real.first().val() : '';
        }

        // New agency, the select's create row, opens the agency modal
        // over this one; the agency it makes comes back as the choice.
        function askForAgency() {
            agencyModal.open({ handBack: function (d) {
                window.TSSGSearchable.addOption($rateAgency, String(d.id), d.name);
                madeAgency = true;
                toast((d && d.message) || 'Agency added.');
            } });
        }

        // Whichever way a modal closes (X, Cancel, the backdrop,
        // Escape), it ends hidden: fn runs then.
        function onHidden($el, fn) {
            if (!window.MutationObserver) return;
            new window.MutationObserver(function () {
                if ($el.prop('hidden')) fn();
            }).observe($el[0], { attributes: true, attributeFilter: ['hidden'] });
        }

        var rateModal = window.TSSGFormModal.bind({
            modal:       $rateModal,
            backdrop:    $('#tssg-tax-rate-backdrop'),
            closeBtn:    $('#tssg-tax-rate-close'),
            cancelBtn:   $('#tssg-tax-rate-cancel'),
            submitBtn:   $('#tssg-tax-rate-submit'),
            feedback:    $('#tssg-tax-rate-feedback'),
            focusOnOpen: $rateName,
            resetForm:   function () {
                $rateName.val('');
                $ratePercent.val('');
                $rateAgency.val(firstAgency());
                shown($rateAgency);
                $rateFrom.val(String($rateModal.data('from') || ''));
            },
            onSubmit:    function (api) {
                if (String($rateName.val() || '').trim() === '') {
                    api.feedback('Give the rate a name.', 'error');
                    $rateName.trigger('focus');
                    return;
                }
                if (String($ratePercent.val() || '').trim() === '') {
                    api.feedback('Enter the percentage.', 'error');
                    $ratePercent.trigger('focus');
                    return;
                }
                // No agency exists yet: the rate's first step is making one.
                if (!$rateAgency.val() && !agencies().length) {
                    askForAgency();
                    return;
                }
                if (!$rateAgency.val()) {
                    api.feedback('Choose the agency this tax is paid to.', 'error');
                    focusOn($rateAgency);
                    return;
                }
                if (!$rateFrom.val()) {
                    api.feedback('Choose the first day the percentage applies.', 'error');
                    $rateFrom.trigger('focus');
                    return;
                }

                api.busy('Adding...');
                window.TSSGAjax.post('tssg_af_tax_rate_create', {
                    name:      String($rateName.val() || '').trim(),
                    percent:   String($ratePercent.val() || '').trim(),
                    agency_id: $rateAgency.val(),
                    from:      $rateFrom.val(),
                }, { silentFail: true })
                    .done(function (d) {
                        madeAgency = false;
                        api.feedback((d && d.message) || 'Rate added.', 'success');
                        reloadSoon();
                    })
                    .fail(function (res, textStatus) {
                        api.busy(false);
                        api.feedback(failMessage(res, textStatus, 'The rate was not added.'), 'error');
                    });
            },
        });

        $rateAgency.on('tssg:searchable-add-new', askForAgency);

        // The rate modal closed after an agency was made from it and
        // no rate followed: the tab reads again for the new agency.
        onHidden($rateModal, function () {
            if (madeAgency) window.location.reload();
        });

        // The group heads' Add buttons, the header's Add New options
        // (links to this tab's fragments) and a visit that arrives on
        // a fragment all open the modal in place.
        $('#tssg-tax-rate-add-btn').on('click', function () { rateModal.open(); });
        $('#tssg-tax-agency-add-btn').on('click', function () { agencyModal.open(); });

        $(document).on('click', '.tssg-add-new-option[href*="#tssg-rate-add"], .tssg-add-new-option[href*="#tssg-agency-add"]', function (e) {
            e.preventDefault();
            $('#tssg-add-new-dropdown').prop('hidden', true);
            if (String($(this).attr('href')).indexOf('#tssg-rate-add') !== -1) {
                rateModal.open();
            } else {
                agencyModal.open();
            }
        });

        // A visit that arrived on a fragment opens its modal once. The
        // fragment then leaves the address: the page reads again after
        // an agency or a rate is added, and a fragment still there
        // would open the empty modal over the list it just refreshed.
        var arrived = window.location.hash;
        if (arrived === '#tssg-rate-add' || arrived === '#tssg-agency-add') {
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', window.location.pathname + window.location.search);
            }
            if (arrived === '#tssg-rate-add') {
                rateModal.open();
            } else {
                agencyModal.open();
            }
        }
    });

    // -- The rate page

    // A Y-m-d date as the screens print it (Dec 1, 2026), read as a
    // local date: new Date('2026-12-01') is UTC midnight, which is
    // the day before anywhere west of Greenwich.
    function dayLabel(iso) {
        var parts = String(iso || '').split('-');
        if (parts.length !== 3) return String(iso || '');
        var d = new Date(+parts[0], +parts[1] - 1, +parts[2]);
        return window.TSSGDom && window.TSSGDom.formatDateShort ? window.TSSGDom.formatDateShort(d) : String(iso);
    }

    // One of a page's plain actions: post, show the sentence, read
    // the page again; a refusal shows as an alert and the button
    // comes back.
    function act($btn, title, action, payload, fallback) {
        $btn.prop('disabled', true);
        window.TSSGAjax.post(action, payload, { silentFail: true })
            .done(function (d) {
                answerThenReload(title, (d && d.message) || 'Done.', false);
            })
            .fail(function (res) {
                alertFail(title, res, fallback);
                $btn.prop('disabled', false);
            });
    }

    $(function () {
        var $page = $('.tssg-tax-rate');
        if (!$page.length) return;

        $('#tssg-tax-rate-default-btn').on('click', function () {
            act($(this), 'Make default', 'tssg_af_tax_rate_default', { rate_id: $(this).data('rate-id') }, 'The default rate did not change.');
        });

        $('#tssg-tax-rate-archive-btn').on('click', function () {
            var $btn = $(this);
            window.TSSGAjax.confirmThen({
                title:        'Archive this rate',
                message:      'Archive this rate? It leaves the invoice\'s list; invoices that already charged it keep it. You can restore it later.',
                confirmLabel: 'Archive',
            }, function () {
                act($btn, 'Archive', 'tssg_af_tax_rate_archive', { rate_id: $btn.data('rate-id') }, 'The rate was not archived.');
            });
        });

        $('#tssg-tax-rate-restore-btn').on('click', function () {
            act($(this), 'Restore', 'tssg_af_tax_rate_restore', { rate_id: $(this).data('rate-id') }, 'The rate was not restored.');
        });

        $page.on('click', '.tssg-tax-part-remove-btn', function () {
            var $btn  = $(this);
            var $part = $btn.closest('.tssg-tax-part');

            window.TSSGAjax.confirmThen({
                title:        'Remove this part',
                message:      'Remove ' + $part.data('label') + '? No invoice has used it, so nothing else changes.',
                confirmLabel: 'Remove',
            }, function () {
                act($btn, 'Remove', 'tssg_af_tax_part_remove', { part_id: $part.data('part-id') }, 'The part was not removed.');
            });
        });

        if (!window.TSSGFormModal) return;

        // -- Add a part, and Edit

        var $partModal = $('#tssg-tax-part-modal');
        if ($partModal.length) {
            var $partName    = $('#tssg-tax-part-name');
            var $partPercent = $('#tssg-tax-part-percent');
            var $partAgency  = $('#tssg-tax-part-agency');
            var $partFrom    = $('#tssg-tax-part-from');
            var $partNote    = $('#tssg-tax-part-used-note');
            var $partSubmit  = $('#tssg-tax-part-submit');
            var editing      = { id: 0, used: false };

            var partModal = window.TSSGFormModal.bind({
                modal:       $partModal,
                backdrop:    $('#tssg-tax-part-backdrop'),
                closeBtn:    $('#tssg-tax-part-close'),
                cancelBtn:   $('#tssg-tax-part-cancel'),
                submitBtn:   $partSubmit,
                feedback:    $('#tssg-tax-part-feedback'),
                focusOnOpen: $partName,
                resetForm:   function (extra) {
                    var part = extra || {};
                    editing = { id: parseInt(part.id, 10) || 0, used: !!part.used };

                    $('#tssg-tax-part-title').text(editing.id ? 'Edit part' : 'Add a part');
                    $partSubmit.text(editing.id ? 'Save' : 'Add part');
                    $partName.val(part.name || '');
                    $partPercent.val(part.percent || '').prop('disabled', editing.used);
                    $partAgency.val(part.agencyId ? String(part.agencyId) : '').prop('disabled', editing.used);
                    shown($partAgency);
                    $partFrom.val(part.from || String($partModal.data('from') || '')).prop('disabled', editing.used);
                    $partNote.prop('hidden', !editing.used);
                },
                onSubmit:    function (api) {
                    var label = editing.id ? 'Save' : 'Add part';

                    if (String($partName.val() || '').trim() === '') {
                        api.feedback('Give the part a name.', 'error');
                        $partName.trigger('focus');
                        return;
                    }
                    if (!editing.used && String($partPercent.val() || '').trim() === '') {
                        api.feedback('Enter the percentage.', 'error');
                        $partPercent.trigger('focus');
                        return;
                    }
                    if (!editing.used && !$partAgency.val()) {
                        api.feedback('Choose the agency this part is paid to.', 'error');
                        focusOn($partAgency);
                        return;
                    }

                    var payload = { name: String($partName.val() || '').trim() };
                    if (!editing.used) {
                        payload.percent   = String($partPercent.val() || '').trim();
                        payload.agency_id = $partAgency.val();
                        payload.from      = $partFrom.val();
                    }
                    if (editing.id) {
                        payload.part_id = editing.id;
                    } else {
                        payload.rate_id = $partModal.data('rate-id');
                    }

                    api.busy(editing.id ? 'Saving...' : 'Adding...');
                    window.TSSGAjax.post(editing.id ? 'tssg_af_tax_part_save' : 'tssg_af_tax_part_add', payload, { silentFail: true })
                        .done(function (d) {
                            api.feedback((d && d.message) || 'Saved.', 'success');
                            reloadSoon();
                        })
                        .fail(function (res, textStatus) {
                            // busy(false) puts back the label the button was bound with.
                            api.busy(false);
                            $partSubmit.text(label);
                            api.feedback(failMessage(res, textStatus, 'The part was not saved.'), 'error');
                        });
                },
            });

            $('#tssg-tax-part-add-btn').on('click', function () { partModal.open(); });

            $page.on('click', '.tssg-tax-part-edit-btn', function () {
                var $part = $(this).closest('.tssg-tax-part');
                partModal.open({
                    id:       $part.data('part-id'),
                    name:     $part.data('name'),
                    percent:  $part.data('percent'),
                    agencyId: $part.data('agency-id'),
                    from:     $part.data('from'),
                    used:     String($part.data('used')) === '1',
                });
            });
        }

        // -- Change percentage

        var $changeModal = $('#tssg-tax-part-change-modal');
        if ($changeModal.length) {
            var $changePercent = $('#tssg-tax-part-change-percent');
            var $changeFrom    = $('#tssg-tax-part-change-from');
            var $changeNote    = $('#tssg-tax-part-change-note');
            var changing       = 0;

            var paintNote = function () {
                $changeNote.text($changeFrom.val() ? 'The old percentage stays on every invoice issued before ' + dayLabel($changeFrom.val()) + '.' : '');
            };

            var changeModal = window.TSSGFormModal.bind({
                modal:       $changeModal,
                backdrop:    $('#tssg-tax-part-change-backdrop'),
                closeBtn:    $('#tssg-tax-part-change-close'),
                cancelBtn:   $('#tssg-tax-part-change-cancel'),
                submitBtn:   $('#tssg-tax-part-change-submit'),
                feedback:    $('#tssg-tax-part-change-feedback'),
                focusOnOpen: $changePercent,
                resetForm:   function (extra) {
                    changing = parseInt((extra || {}).id, 10) || 0;
                    $('#tssg-tax-part-change-label').text((extra || {}).label || '');
                    $changePercent.val('');
                    $changeFrom.val(String($changeModal.data('today') || ''));
                    paintNote();
                },
                onSubmit:    function (api) {
                    if (String($changePercent.val() || '').trim() === '') {
                        api.feedback('Enter the new percentage.', 'error');
                        $changePercent.trigger('focus');
                        return;
                    }
                    if (!$changeFrom.val()) {
                        api.feedback('Choose the first day the new percentage applies.', 'error');
                        $changeFrom.trigger('focus');
                        return;
                    }

                    api.busy('Changing...');
                    window.TSSGAjax.post('tssg_af_tax_part_change', {
                        part_id: changing,
                        percent: String($changePercent.val() || '').trim(),
                        from:    $changeFrom.val(),
                    }, { silentFail: true })
                        .done(function (d) {
                            api.feedback((d && d.message) || 'Changed.', 'success');
                            reloadSoon(1400);
                        })
                        .fail(function (res, textStatus) {
                            api.busy(false);
                            api.feedback(failMessage(res, textStatus, 'The percentage did not change.'), 'error');
                        });
                },
            });

            $changeFrom.on('input change', paintNote);

            $page.on('click', '.tssg-tax-part-change-btn', function () {
                var $part = $(this).closest('.tssg-tax-part');
                changeModal.open({ id: $part.data('part-id'), label: $part.data('label') });
            });
        }

        // -- End

        var $endModal = $('#tssg-tax-part-end-modal');
        if ($endModal.length) {
            var $endDay = $('#tssg-tax-part-end-day');
            var ending  = 0;

            var endModal = window.TSSGFormModal.bind({
                modal:     $endModal,
                backdrop:  $('#tssg-tax-part-end-backdrop'),
                closeBtn:  $('#tssg-tax-part-end-close'),
                cancelBtn: $('#tssg-tax-part-end-cancel'),
                submitBtn: $('#tssg-tax-part-end-submit'),
                feedback:  $('#tssg-tax-part-end-feedback'),
                resetForm: function (extra) {
                    ending = parseInt((extra || {}).id, 10) || 0;
                    $('#tssg-tax-part-end-label').text((extra || {}).label || '');
                    $endDay.val(String($endModal.data('today') || ''));
                },
                onSubmit:  function (api) {
                    if (!$endDay.val()) {
                        api.feedback('Choose the last day.', 'error');
                        $endDay.trigger('focus');
                        return;
                    }

                    api.busy('Ending...');
                    window.TSSGAjax.post('tssg_af_tax_part_end', { part_id: ending, last_day: $endDay.val() }, { silentFail: true })
                        .done(function (d) {
                            api.feedback((d && d.message) || 'Ended.', 'success');
                            reloadSoon(1400);
                        })
                        .fail(function (res, textStatus) {
                            api.busy(false);
                            api.feedback(failMessage(res, textStatus, 'The part was not ended.'), 'error');
                        });
                },
            });

            $page.on('click', '.tssg-tax-part-end-btn', function () {
                var $part = $(this).closest('.tssg-tax-part');
                endModal.open({ id: $part.data('part-id'), label: $part.data('label') });
            });
        }
    });

    // -- The agency page: Archive and Restore

    $(function () {
        $('#tssg-tax-agency-archive-btn').on('click', function () {
            var $btn = $(this);
            window.TSSGAjax.confirmThen({
                title:        'Archive this agency',
                message:      'Archive this agency? It leaves the pickers and its account under Sales Tax Payable is archived with it. Its periods and history stay.',
                confirmLabel: 'Archive',
            }, function () {
                act($btn, 'Archive', 'tssg_af_tax_agency_archive', { agency_id: $btn.data('agency-id') }, 'The agency was not archived.');
            });
        });

        $('#tssg-tax-agency-restore-btn').on('click', function () {
            act($(this), 'Restore', 'tssg_af_tax_agency_restore', { agency_id: $(this).data('agency-id') }, 'The agency was not restored.');
        });
    });

    // -- The Taxes settings tab: a year's own 1099 threshold

    $(function () {
        var $modal = $('#tssg-tax-threshold-modal');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $amount = $('#tssg-tax-threshold-amount');
        var $clear  = $('#tssg-tax-threshold-clear');
        var year    = 0;

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-tax-threshold-backdrop'),
            closeBtn:    $('#tssg-tax-threshold-close'),
            cancelBtn:   $('#tssg-tax-threshold-cancel'),
            submitBtn:   $('#tssg-tax-threshold-submit'),
            feedback:    $('#tssg-tax-threshold-feedback'),
            focusOnOpen: $amount,
            resetForm:   function (extra) {
                var row = extra || {};
                year = parseInt(row.year, 10) || 0;

                $('#tssg-tax-threshold-title').text('1099 threshold for ' + year);
                $('#tssg-tax-threshold-shipped').text('The shipped figure is ' + (row.shipped || '') + '.');
                $amount.val(row.own || '');
                $clear.prop('hidden', !row.own).prop('disabled', false);
            },
            onSubmit:    function (api) {
                if (!(cents($amount.val()) > 0)) {
                    api.feedback('Enter the threshold as an amount above zero.', 'error');
                    $amount.trigger('focus');
                    return;
                }

                api.busy('Saving...');
                window.TSSGAjax.post('tssg_af_1099_threshold_save', { year: year, amount: (cents($amount.val()) / 100).toFixed(2) }, { silentFail: true })
                    .done(function (d) {
                        api.feedback((d && d.message) || 'Saved.', 'success');
                        reloadSoon();
                    })
                    .fail(function (res, textStatus) {
                        api.busy(false);
                        api.feedback(failMessage(res, textStatus, 'The threshold was not saved.'), 'error');
                    });
            },
        });

        $clear.on('click', function () {
            $clear.prop('disabled', true);
            window.TSSGAjax.post('tssg_af_1099_threshold_clear', { year: year }, { silentFail: true })
                .done(function (d) {
                    modal.feedback((d && d.message) || 'Cleared.', 'success');
                    reloadSoon();
                })
                .fail(function (res, textStatus) {
                    $clear.prop('disabled', false);
                    modal.feedback(failMessage(res, textStatus, 'The threshold was not cleared.'), 'error');
                });
        });

        $(document).on('click', '.tssg-tax-threshold-edit', function () {
            var $row = $(this).closest('tr');
            modal.open({ year: $row.data('year'), own: String($row.data('own') || ''), shipped: String($row.data('shipped') || '') });
        });
    });

    // -- The empty Sales tax tab: Set up sales tax

    $(function () {
        var $modal = $('#tssg-tax-setup-modal');
        if (!$modal.length || !window.TSSGFormModal) return;

        var $agency  = $('#tssg-tax-setup-agency');
        var $cadence = $('#tssg-tax-setup-cadence');
        var $dueDay  = $('#tssg-tax-setup-due-day');
        var $rate    = $('#tssg-tax-setup-rate');
        var $percent = $('#tssg-tax-setup-percent');

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-tax-setup-backdrop'),
            closeBtn:    $('#tssg-tax-setup-close'),
            cancelBtn:   $('#tssg-tax-setup-cancel'),
            submitBtn:   $('#tssg-tax-setup-submit'),
            feedback:    $('#tssg-tax-setup-feedback'),
            focusOnOpen: $agency,
            onSubmit:    function (api) {
                if (String($agency.val() || '').trim() === '') {
                    api.feedback('Name the agency you file with.', 'error');
                    $agency.trigger('focus');
                    return;
                }
                if (String($rate.val() || '').trim() === '') {
                    api.feedback('Name the rate.', 'error');
                    $rate.trigger('focus');
                    return;
                }
                if (String($percent.val() || '').trim() === '') {
                    api.feedback('Enter the percentage you charge.', 'error');
                    $percent.trigger('focus');
                    return;
                }

                api.busy('Setting up...');
                window.TSSGAjax.post('tssg_af_tax_setup', {
                    agency_name: String($agency.val() || '').trim(),
                    cadence:     $cadence.val(),
                    due_day:     $dueDay.val(),
                    rate_name:   String($rate.val() || '').trim(),
                    percent:     String($percent.val() || '').trim(),
                }, { silentFail: true })
                    .done(function (d) {
                        api.feedback((d && d.message) || 'Sales tax is set up.', 'success');
                        reloadSoon();
                    })
                    .fail(function (res, textStatus) {
                        api.busy(false);
                        api.feedback(failMessage(res, textStatus, 'Sales tax was not set up.'), 'error');
                    });
            },
        });

        $('#tssg-tax-setup-open').on('click', function () { modal.open(); });
    });
})(jQuery, window);
