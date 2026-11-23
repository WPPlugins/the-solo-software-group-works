// assets/js/admin/setting-reveal.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Settings page client hooks.
 *
 * Reveal toggle: wired to .tssg-reveal-toggle buttons in a
 * secret's field (x-tssg.secret-input). Flips input type between
 * password and text so a key can be checked as it is typed; a
 * saved key is drawn as its last four and has nothing to show.
 * Autosave key, value, and class are unaffected.
 *
 * Select on click: wired to .tssg-select-on-click inputs
 * (share-link inputs such as the SMS consent link). One
 * click selects the value for copy.
 *
 * Checkbox reveal: a checkbox carrying data-reveal-target="<sel>"
 * shows or hides the matching element(s) based on its checked
 * state, set on load and on change. Used by the tax, refund,
 * and overdue checkboxes to reveal their config rows.
 *
 * Value reveal: a container carrying data-reveal-key="<setting>"
 * and data-reveal-value="<value>" shows when the matching
 * [data-autosave-key] input holds that value, synced on load and
 * on change. data-reveal-value accepts a pipe-separated list
 * (e.g. "percent|flat") that shows on any listed value. Drives
 * the AI provider mode blocks and the deposit and late fee
 * config groups.
 *
 * Amount symbol sync: a .tssg-amount-field carrying
 * data-percent-field="<setting>" mirrors that toggle's value
 * onto its data-type (percent, percentage, or 1 show %,
 * anything else $), so the in-field symbol follows the
 * percent/flat choice.
 *
 * Amount-field focus: selects the value on focus so a stored
 * number is replaced by typing. amount-field.js is not enqueued
 * on the settings page, so settings amount fields get the same
 * behavior here.
 *
 * Requires: jQuery
 */

jQuery(function ($) {
    'use strict';

    $(document).on('click', '.tssg-reveal-toggle', function (e) {
        e.preventDefault();

        var $btn   = $(this);
        var target = $btn.data('target');
        var $input = $('#' + target);

        if (!$input.length) return;

        var isMasked = $input.attr('type') === 'password';

        $input.attr('type', isMasked ? 'text' : 'password');
        $btn.text(isMasked ? 'Hide' : 'Show');
        $btn.attr('aria-pressed', isMasked ? 'true' : 'false');
        $btn.attr('aria-label', isMasked ? 'Hide value' : 'Show value');
    });

    $(document).on('click', '.tssg-select-on-click', function () {
        this.select();
    });

    function syncReveal(cb) {
        var sel = $(cb).data('reveal-target');
        if (sel) {
            $(sel).toggle(cb.checked);
        }
    }

    $('input[type="checkbox"][data-reveal-target]').each(function () {
        syncReveal(this);
    });

    $(document).on('change', 'input[type="checkbox"][data-reveal-target]', function () {
        syncReveal(this);
    });

    function syncValueReveals(key) {
        var $source = $('[data-autosave-key="' + key + '"]').first();
        if (!$source.length) return;

        var value = String($source.val());

        $('[data-reveal-key="' + key + '"]').each(function () {
            var accepted = String($(this).data('reveal-value')).split('|');
            $(this).toggle(accepted.indexOf(value) !== -1);
        });
    }

    function syncAmountSymbol(key, value) {
        var $fields = $('.tssg-amount-field[data-percent-field="' + key + '"]');
        if (!$fields.length) return;

        var isPercent = value === '1' || value === 'percent' || value === 'percentage';
        $fields.attr('data-type', isPercent ? 'percent' : 'flat');
    }

    var revealKeys = {};
    $('[data-reveal-key]').each(function () {
        revealKeys[$(this).data('reveal-key')] = true;
    });
    Object.keys(revealKeys).forEach(syncValueReveals);

    $(document).on('change', '[data-autosave-key]', function () {
        var key = $(this).data('autosave-key');
        if (revealKeys[key]) syncValueReveals(key);
        syncAmountSymbol(key, String($(this).val()));
    });

    // Select all on focus so typing replaces the value with no
    // backspacing. Block the trailing mouseup so a click-to-focus
    // does not collapse the selection back to a caret.
    $(document).on('focus', '.tssg-amount-field input', function () {
        $(this).one('mouseup.tssgamount', function (e) {
            e.preventDefault();
        });
        this.select();
    });
});
