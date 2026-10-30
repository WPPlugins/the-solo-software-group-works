// assets/js/admin/cron-actions.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Background-task actions on Settings > System.
 *
 *   Run now     -> tssg_cron_run, runs one scheduler tick and
 *                  reports how many tasks fired.
 *   Regenerate  -> tssg_cron_regenerate, confirms first (the old
 *                  URL stops working immediately), then swaps the
 *                  URL field in place.
 *
 * Nonces and the AJAX URL come from the global tssgNonces /
 * tssgHeaderData maps, so no per-page localization is needed.
 *
 * Requires: jQuery, TSSGAjax
 */

jQuery(function ($) {
    'use strict';

    var $panel = $('#tssg-cron-panel');
    if (!$panel.length) return;

    var $status = $('#tssg-cron-action-status');

    function flash(message) {
        if ($status.length) $status.text(message || '');
    }

    // Run now
    $panel.on('click', '#tssg-cron-run', function (e) {
        e.preventDefault();
        var $btn = $(this);

        TSSGAjax.withBusy($btn, 'Running...', function () {
            return TSSGAjax.post('tssg_cron_run', {})
                .done(function (data) {
                    flash(data.message || 'Done.');
                    $('#tssg-cron-last-run').text(data.last_run_human || 'just now');
                });
        });
    });

    // Regenerate URL (confirm first -- invalidates the current URL)
    $panel.on('click', '#tssg-cron-regenerate', function (e) {
        e.preventDefault();

        TSSGAjax.confirmPost(
            {
                title: 'Regenerate cron URL?',
                message: 'The current URL stops working immediately. Any external cron you set up must be updated with the new one.',
                confirmLabel: 'Regenerate',
                confirmClass: 'tssg-modal-btn-warning'
            },
            'tssg_cron_regenerate',
            {}
        ).done(function (data) {
            if (data.url) $('#tssg-cron-url').val(data.url);
            flash(data.message || 'New URL generated.');
        });
    });
});
