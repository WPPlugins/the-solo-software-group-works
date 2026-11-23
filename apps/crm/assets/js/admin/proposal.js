// assets/js/admin/proposal.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Proposal edit page: totals init, date range hint, expiry preset
 * wiring, and reminder / follow-up scheduling guards.
 *
 * Totals are owned by TSSGTotals; line items by TSSGLineItems;
 * expiry preset by TSSGDatePreset; contact dropdown by
 * TSSGContactPicker. The deposit section belongs to
 * deposit-control.js, which repaints from tssg:totals-recomputed.
 *
 * Requires: jQuery, TSSGAjax, TSSGTotals, TSSGDatePreset,
 *           TSSGContactPicker, TSSGLineItems, TSSGDom
 */

jQuery(function ($) {
    'use strict';

    // ================================================================
    //  TOTALS SECTION (quotes and estimates with line items)
    // ================================================================

    if ($('#tssg-totals-section').length) {
        TSSGTotals.init({
            // A removed change-order line is struck and excluded from
            // the running total; the server recompute excludes it too.
            lineItemAmountSel: '#tssg-line-items-section .tssg-line-item:not(.tssg-line-item--removed) .tssg-li-amount',
        });
    }

    // A new client that brings a tax rate of their own or a tax
    // exemption changes the rate and the lines' switches on the
    // server; the page reloads to draw them. Any other client change
    // leaves the page as it is.
    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || data.field !== 'client_id') return;
        if (data.responseData && data.responseData.tax_changed) {
            TSSGDom.reloadPage();
        }
    });

    // ================================================================
    //  EXPIRY PRESET
    // ================================================================

    TSSGDatePreset.init({
        preset:      '#tssg-expiry-preset',
        target:      '[data-field="expiry_date"]',
        customWrap:  '#tssg-custom-expiry-wrap',
        hint:        '#tssg-expiry-hint',
        focusCustom: true,
    });

    // ================================================================
    //  SCHEDULING GUARDS (reminder / follow-up vs expiry)
    //
    //  A follow-up fires N days after sending; a reminder fires N
    //  days before expiry. Either is pointless once it would land on
    //  or after expiry, and a reminder needs an expiry to count back
    //  from. Disable those options; reset a now-invalid choice to
    //  "none". The backend enforces the same gate, so this is purely
    //  to stop the user picking an impossible combination.
    // ================================================================

    var $reminderDays = $('#tssg-reminder-days');
    var $followupDays = $('#tssg-followup-days');
    var $expiryPreset = $('#tssg-expiry-preset');
    var $expiryDate   = $('[data-field="expiry_date"]');

    function expiryWindowDays() {
        var preset = $expiryPreset.val();
        if (preset === '' || preset == null) return null;

        if (preset === 'custom') {
            var iso = $expiryDate.val();
            if (!iso) return null;
            var d = new Date(iso + 'T00:00:00');
            if (isNaN(d.getTime())) return null;
            var today = new Date();
            today.setHours(0, 0, 0, 0);
            return Math.round((d - today) / 86400000);
        }

        var n = parseInt(preset, 10);
        return isNaN(n) ? null : n;
    }

    function pruneScheduleOptions($sel, windowDays) {
        if (!$sel.length) return;

        $sel.find('option').each(function () {
            var v   = parseInt($(this).val(), 10) || 0;
            var bad = v > 0 && windowDays !== null && windowDays > 0 && v >= windowDays;
            $(this).prop('disabled', bad);
        });

        if ($sel.find('option:selected').prop('disabled')) {
            $sel.val('0').trigger('change');
        }
    }

    function applyScheduleGuards() {
        var win = expiryWindowDays();

        // A reminder needs an expiry date to count back from.
        $reminderDays.prop('disabled', win === null || win <= 0);

        pruneScheduleOptions($reminderDays, win);
        pruneScheduleOptions($followupDays, win);
    }

    if ($reminderDays.length || $followupDays.length) {
        $expiryPreset.on('change', applyScheduleGuards);
        $expiryDate.on('change', applyScheduleGuards);
        applyScheduleGuards();
    }

    // ================================================================
    //  DATE RANGE HINT
    // ================================================================

    var $startDate = $('[data-field="start_date"]');
    var $endDate   = $('[data-field="end_date"]');
    var $rangeHint = $('#tssg-date-range-hint');

    function updateDateRangeHint() {
        if (!$startDate.length || !$endDate.length || !$rangeHint.length) return;

        var sv = $startDate.val();
        var ev = $endDate.val();

        $rangeHint.removeClass('is-warning is-info');

        if (!sv && !ev) { $rangeHint.text(''); return; }

        var today = new Date();
        today.setHours(0, 0, 0, 0);

        var s = sv ? new Date(sv + 'T00:00:00') : null;
        var e = ev ? new Date(ev + 'T00:00:00') : null;

        if (s && !e) {
            if (!isNaN(s) && s < today) {
                $rangeHint.text('Start date is in the past').addClass('is-info');
            } else {
                $rangeHint.text('');
            }
            return;
        }

        if (!s && e) { $rangeHint.text(''); return; }
        if (isNaN(s) || isNaN(e)) { $rangeHint.text(''); return; }

        if (e < s) {
            $rangeHint.text('End date is before start date').addClass('is-warning');
            return;
        }

        var diffDays = Math.round((e - s) / 86400000);
        var text = '';

        if (diffDays === 0) {
            text = 'Same day';
        } else {
            var parts = [];
            var weeks = Math.floor(diffDays / 7);
            var days  = diffDays % 7;
            if (weeks) parts.push(weeks + ' week' + (weeks > 1 ? 's' : ''));
            if (days)  parts.push(days  + ' day'  + (days  > 1 ? 's' : ''));
            text = parts.join(', ');
        }

        if (s < today) {
            $rangeHint.text('Start date is in the past. ' + text).addClass('is-info');
        } else {
            $rangeHint.text(text);
        }
    }

    $startDate.add($endDate).on('change input', updateDateRangeHint);
    updateDateRangeHint();

    // ================================================================
    //  LINE ITEMS (delegated to TSSGLineItems core)
    // ================================================================

    if ($('#tssg-line-items-section').length) {
        TSSGLineItems.init('#tssg-line-items-section');

        // A line item edit can move a sent proposal to revised;
        // proposal-refresh.js re-renders the badge and the send
        // panel from the server when it does.

        // Change order: toggle a carried line between carried and
        // removed. The row swaps its struck state and the running
        // total recomputes; the server persists the role.
        $('#tssg-line-items-section').on('click', '.tssg-line-item__role-toggle', function (e) {
            e.stopPropagation();

            var $btn = $(this);
            var $row = $btn.closest('.tssg-line-item');
            var id   = $row.data('item-id');
            // attr, not data: the done handler below rewrites the
            // attribute, and jQuery's data cache would keep the first.
            var role = String($btn.attr('data-target-role'));
            if (!id || (role !== 'removed' && role !== 'carried')) return;

            window.TSSGAjax.withBusy($btn, $btn.html(), function () {
                return window.TSSGAjax.post('tssg_proposal_line_item', {
                    action_type: 'set_role',
                    item_id:     id,
                    change_role: role,
                }).done(function (d) {
                    var removed = role === 'removed';
                    $row.toggleClass('tssg-line-item--removed', removed)
                        .toggleClass('tssg-line-item--carried', !removed)
                        .attr('data-change-role', role);

                    $btn.attr('data-target-role', removed ? 'carried' : 'removed')
                        .attr('title', removed ? 'Restore line' : 'Remove line');
                    $btn.find('.dashicons')
                        .attr('class', 'dashicons ' + (removed ? 'dashicons-undo' : 'dashicons-minus'));

                    $row.find('.tssg-line-item__role-tag')
                        .attr('class', 'tssg-line-item__role-tag tssg-line-item__role-tag--' + role)
                        .text(removed ? 'Removed' : 'Carried');

                    $(document).trigger('tssg:line-item-changed');
                    $('#tssg-line-items-section').trigger('tssg:li-role-changed', [d]);
                });
            });
        });
    }
});
