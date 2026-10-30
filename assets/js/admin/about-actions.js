// assets/js/admin/about-actions.js
// Copyright (c) 2026 The Solo Software Group

/**
 * About panel on Settings > System.
 *
 *   Check for updates -> tssg_update_check, forgets the cached
 *                        answers, lets core ask again, and repaints
 *                        the version pill, the Update link, the
 *                        What's new link, and the checked line.
 *
 * The Update button itself is a plain link to core's upgrade
 * screen, so there is nothing to bind for it here.
 *
 * Nonces and the AJAX URL come from the global tssgNonces /
 * tssgHeaderData maps, so no per-page localization is needed.
 *
 * Requires: jQuery, TSSGAjax
 */

jQuery(function ($) {
    'use strict';

    var $panel = $('#tssg-about-panel');
    if (!$panel.length) return;

    var $status = $('#tssg-about-action-status');

    function flash(message) {
        if ($status.length) $status.text(message || '');
    }

    function paint(data) {
        $('#tssg-about-status-pill').attr('data-state', data.statusState || 'idle');
        $('#tssg-about-status-label').text(data.statusLabel || '');

        var $update  = $('#tssg-about-update');
        var $details = $('#tssg-about-details');

        if (data.hasUpdate && data.updateUrl) {
            $('#tssg-about-available').text(data.available || '');
            $update.attr('href', data.updateUrl).show();
        } else {
            $update.hide();
        }

        if (data.detailsUrl) {
            $details.attr('href', data.detailsUrl).show();
        } else {
            $details.hide();
        }

        if (data.checkedAt) {
            $('#tssg-about-checked-at').text(data.checkedAt);
            $('#tssg-about-checked').show();
        }
    }

    $panel.on('click', '#tssg-about-check', function (e) {
        e.preventDefault();
        var $btn = $(this);

        TSSGAjax.withBusy($btn, 'Checking...', function () {
            return TSSGAjax.post('tssg_update_check', {})
                .done(function (data) {
                    paint(data);
                    flash(data.message || 'Checked.');
                });
        });
    });
});
