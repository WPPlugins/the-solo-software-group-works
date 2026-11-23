// assets/js/admin/item-suggestions.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Suggested from your invoices, above the Items rows of the Library
 * (CRM_V2.md, section 12). Add makes the item its row offers: the
 * row leaves the panel and the list below is fetched again, so the
 * new item is in it. The X in the panel's corner is a Works Admin's
 * and hides the panel for everyone; the toast it raises offers Undo,
 * and afterwards the Library's header carries Suggestions, which
 * brings the panel back.
 *
 * The panel shows its first rows and keeps the rest behind Show
 * more. A row that leaves makes room for the next one waiting, and
 * the panel goes when its last row does.
 *
 * Requires: jQuery, TSSGAjax, TSSGToast (optional)
 */

jQuery(function ($) {
    'use strict';

    var ACTION = 'tssg_item_suggestion';

    // Back for everyone, then the page again, so the panel is drawn
    // with the suggestions as they stand now.
    function bringBack() {
        return window.TSSGAjax.post(ACTION, { action_type: 'show' }).done(function () {
            window.location.reload();
        });
    }

    // -- Suggestions, in the header, while the panel is hidden

    $(document).on('click', '#tssg-item-suggestions-show', function () {
        window.TSSGAjax.withBusy($(this), 'Suggestions', bringBack);
    });

    var $panel = $('#tssg-item-suggestions');
    if (!$panel.length) return;

    var ROW   = '.tssg-item-suggestion';
    var $more = $panel.find('.tssg-item-suggestions__more');

    function waiting() {
        return $panel.find(ROW).filter('[hidden]');
    }

    // Show more names how many rows still wait, and goes with the last.
    function settleMore() {
        var count = waiting().length;

        if (count === 0) {
            $more.closest('.tssg-item-suggestions__actions').remove();
            return;
        }

        $more.text('Show ' + count + ' more');
    }

    function leave() {
        $panel.slideUp(200, function () { $panel.remove(); });
    }

    // -- Add

    $panel.on('click', '.tssg-item-suggestion__add', function () {
        var $btn = $(this);
        var $row = $btn.closest(ROW);

        window.TSSGAjax.withBusy($btn, 'Adding...', function () {
            return window.TSSGAjax.post(ACTION, {
                action_type: 'add',
                title:       String($row.data('title')),
            }).done(function (d) {
                if (window.TSSGToast && d.message) window.TSSGToast.show({ message: d.message });

                $row.remove();

                if (!$panel.find(ROW).length) {
                    leave();
                } else {
                    // The next row waiting takes the place of the one added.
                    waiting().first().prop('hidden', false);
                    settleMore();
                }

                $(document).trigger('tssg:list-refresh');
            });
        });
    });

    // -- Show more

    $more.on('click', function () {
        waiting().prop('hidden', false);
        settleMore();
    });

    // -- Hide, for everyone
    //
    // The X asks nothing first: the toast that follows says what it
    // did and offers Undo, and Suggestions in the header stays as the
    // way back after the toast has gone.

    $panel.on('click', '.tssg-item-suggestions__close', function () {
        var $btn = $(this).prop('disabled', true);

        window.TSSGAjax.post(ACTION, { action_type: 'hide' })
            .done(function (d) {
                leave();

                if (!window.TSSGToast) return;

                window.TSSGToast.undo({
                    message: d.message || 'Suggestions hidden for everyone.',
                    onUndo:  bringBack,
                });
            })
            .fail(function () {
                $btn.prop('disabled', false);
            });
    });
});
