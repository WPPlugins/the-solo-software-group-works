// assets/js/admin/books-reading.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Books dashboard's setup card while Books reads the CRM's
 * history after Finish (modules/setup.md 4): the progress line is
 * asked for again a few seconds after each answer, so it moves, and
 * each ask keeps the read moving (SetupReadingHandler). Once the
 * read has finished the card says so and offers the dashboard again,
 * whose figures were drawn while the read ran.
 *
 * Handles:
 *   [data-books-reading] with a [data-books-reading-done] line: the
 *     card. The wizard's last step carries the same line without it
 *     and repaints its own (books-setup.js).
 *
 * Requires: jQuery, TSSGAjax
 */

(function (window, $) {
    'use strict';

    var $card = $('[data-books-reading]').has('[data-books-reading-done]');
    if (!$card.length) return;

    var PAUSE = 4000;

    function ask() {
        window.TSSGAjax.post('tssg_af_setup_reading', {}, { silentFail: true })
            .done(function (data) {
                if (data.line) {
                    $card.find('[data-books-reading-line]').text(data.line);
                    window.setTimeout(ask, PAUSE);
                    return;
                }

                $card.find('[data-books-reading-line]').prop('hidden', true);
                $card.find('[data-books-reading-done]').prop('hidden', false);
            })
            .fail(function () {
                window.setTimeout(ask, PAUSE * 4);
            });
    }

    window.setTimeout(ask, PAUSE);

}(window, jQuery));
