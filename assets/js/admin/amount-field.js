// assets/js/admin/amount-field.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGAmountField - keeps the in-field $ / % symbol on an
 * <x-tssg.amount-field> matching its driving toggle, and selects
 * the value on focus so a stored or inherited number is replaced
 * by typing instead of needing manual clearing.
 *
 * Each amount field carries data-percent-field="<toggle field>".
 * The toggle value may be 1/0 (boolean column) or
 * 'percent'/'flat' (string column), so one handler serves promo
 * codes and proposal deposits alike.
 *
 * The symbol is reconciled on load as well as on change. Server
 * side, AmountField::dataType() reads the model directly and
 * treats an empty value as flat, while SegmentedToggle applies
 * its own first-option default when allow-clear is false. On a
 * record whose driving column is empty the two disagree and the
 * page renders a percent toggle beside a dollar sign. The hidden
 * toggle input is the single source of truth, so reading it once
 * on load settles the pair no matter which value the model had.
 *
 * Self-initializing; no per-page wiring required.
 *
 * Requires: jQuery
 */

jQuery(function ($) {
    'use strict';

    function modeFor(value) {
        var v = String(value);
        return (v === '1' || v === 'percent') ? 'percent' : 'flat';
    }

    function applyMode(field, value) {
        if (!field) return;

        $('.tssg-amount-field[data-percent-field="' + field + '"]')
            .attr('data-type', modeFor(value));
    }

    $('.tssg-amount-field[data-percent-field]').each(function () {
        var field   = $(this).attr('data-percent-field');
        var $driver = $('[data-field="' + field + '"]').first();

        if ($driver.length) {
            applyMode(field, $driver.val());
        }
    });

    $(document).on('change', '[data-field]', function () {
        applyMode($(this).data('field'), $(this).val());
    });

    // Select all on focus so typing replaces the current value
    // (e.g. an inherited tax rate) with no backspacing. Block the
    // trailing mouseup so a click-to-focus does not collapse the
    // selection back to a caret.
    $(document).on('focus', '.tssg-amount-field input', function () {
        $(this).one('mouseup.tssgamount', function (e) {
            e.preventDefault();
        });
        this.select();
    });
});
