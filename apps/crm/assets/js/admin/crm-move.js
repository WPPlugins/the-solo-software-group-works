// assets/js/admin/crm-move.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The CRM's cards on the Move from QuickBooks page (IMPORT_EXPORT.md,
 * The move). Core's move.js owns the files, Check and Import, and
 * sends every choice marked data-move-key with the run; this adds
 * what is the CRM's own inside its cards.
 *
 * Handles:
 *   Set every credit memo to: one select above the Credits in this
 *     file table that sets each credit memo's choice at once. A
 *     payment's row is left alone, since Goodwill credit is no
 *     choice for one.
 *   Send a welcome: queues the client import's welcome for the
 *     clients a Customers run made (tssg_import_welcome), once.
 *   Turn on reminders for 5 invoices: releases the hold on a run's
 *     invoices, reminders and late fees alike
 *     (tssg_move_invoices_release), and redraws the card's account
 *     of the run from what the handler answers.
 *
 * Requires: jQuery, TSSGAjax
 */

(function ($, window) {
    'use strict';

    $(function () {
        var $root = $('.tssg-move');
        if (!$root.length) return;

        function say($wrap, message, type) {
            if (!$wrap.length) return;
            if (window.TSSGDom && window.TSSGDom.flashFeedback) {
                window.TSSGDom.flashFeedback($wrap, message, type || 'success', 0);
                return;
            }
            $wrap.find('.tssg-send-feedback-msg').text(message);
            $wrap.show();
        }

        // -- Credits in this file

        $root.on('change', '[data-crm-move-all-memos]', function () {
            var choice = String($(this).val() || '');
            if (!choice) return;

            $(this).closest('[data-move-card]')
                .find('select[data-crm-move-what="memo"]')
                .val(choice)
                .trigger('change');
        });

        // -- The welcome

        $root.on('click', '[data-crm-move-welcome]', function () {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;

            window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Queuing...');

            window.TSSGAjax.post('tssg_import_welcome', { token: $btn.attr('data-token') }, { silentFail: true })
                .done(function (d) {
                    var queued = d && d.queued !== undefined ? d.queued : 0;
                    $btn.text(queued === 1 ? 'Welcome queued for 1 client' : 'Welcome queued for ' + queued + ' clients');
                })
                .fail(function (res) {
                    $btn.prop('disabled', false).text(window.TSSGAjax.message(res, 'The welcome could not be queued. Try again.'));
                });
        });

        // -- Reminders and late fees

        $root.on('click', '[data-crm-move-release]', function () {
            var $btn  = $(this);
            var $hold = $btn.closest('[data-crm-move-hold]');
            if ($btn.prop('disabled')) return;

            window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Turning on...');

            window.TSSGAjax.post('tssg_move_invoices_release', { token: $btn.attr('data-token') }, { silentFail: true })
                .done(function (d) {
                    var $fresh = $(d.html || '');
                    $hold.replaceWith($fresh);
                    say($fresh.find('[data-crm-move-hold-feedback]'), d.message || 'Reminders and late fees are on.', 'success');
                })
                .fail(function (res) {
                    $btn.prop('disabled', false);
                    say($hold.find('[data-crm-move-hold-feedback]'), window.TSSGAjax.message(res, 'That could not be done. Try again.'), 'error');
                });
        });
    });
})(jQuery, window);
