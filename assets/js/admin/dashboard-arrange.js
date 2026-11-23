// assets/js/admin/dashboard-arrange.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Arrange, on the dashboard: the person's own order for the active
 * app's panels (APPS.md, Dashboard).
 *
 * Arrange stands at the right of the title bar. It folds every
 * movable panel to its bar, the line item's handle beside the
 * panel's name, so the whole list fits a phone's screen and a panel
 * can be carried past the rest, and it turns into Done, which
 * unfolds them again, as Escape does. The bars move the way line
 * items move, through TSSGLineItems.bindDragDrop (a mouse drag, a
 * touch drag, and Alt with Up or Down on a focused handle), and each
 * move saves the order at once, as a line's reorder does, so there
 * is nothing to lose by leaving. Reset, beside Done while the order
 * is the person's own, puts the panels back in the app's order and
 * forgets the person's.
 *
 * Handles:
 *   - showing Arrange where two or more panels are drawn
 *   - folding and unfolding the panels
 *   - saving each move (tssg_dashboard_order) and the reset
 *     (tssg_dashboard_order_reset), one request at a time
 *
 * Requires: jQuery, TSSGAjax, TSSGLineItems
 */

(function ($) {
    'use strict';

    var PANEL = '.tssg-dashboard-panel';

    $(function () {
        var $board  = $('.tssg-dashboard');
        var $list   = $board.find('.tssg-dashboard__panels');
        var $toggle = $('[data-arrange-toggle]');
        var $reset  = $('[data-arrange-reset]');

        // One panel has nothing to be arranged against.
        if (!$toggle.length || $list.children(PANEL).length < 2) return;

        var app    = $list.attr('data-app');
        var custom = $list.attr('data-custom') === '1';

        $toggle.prop('hidden', false);

        // -- Folding

        function arranging() {
            return $board.hasClass('is-arranging');
        }

        // Reset is offered only while the panels are folded and the
        // order on the page is the person's own.
        function offerReset() {
            $reset.prop('hidden', !(arranging() && custom));
        }

        // Folding and unfolding change the page's length under the
        // person: the list is brought back into view where its top has
        // gone under the sticky header (its scroll-margin-top,
        // dashboard.css), and focus then moves without a second jump.
        function reveal() {
            var list   = $list[0];
            var margin = parseFloat(window.getComputedStyle(list).scrollMarginTop) || 0;

            if (list.getBoundingClientRect().top >= margin) return;

            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            list.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
        }

        function fold() {
            $board.addClass('is-arranging');
            $toggle.addClass('is-on');
            offerReset();
            reveal();
            $list.find('.tssg-dashboard-panel__grip')[0].focus({ preventScroll: true });
        }

        function unfold() {
            $board.removeClass('is-arranging');
            $toggle.removeClass('is-on');
            offerReset();
            reveal();
            $toggle[0].focus({ preventScroll: true });
        }

        $toggle.on('click', function () {
            if (arranging()) {
                unfold();
            } else {
                fold();
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && arranging()) {
                unfold();
            }
        });

        // -- Saving, one request at a time

        // A save carries the whole order, so only the latest counts. A
        // move made while a save is on its way waits for it and then
        // sends the order as it stands, so a slower request can never
        // land last with an older order; a reset waits the same way,
        // and whichever was pressed last is what is sent.
        var sending = false;
        var waiting = '';

        function keys() {
            return $list.children(PANEL).map(function () {
                return $(this).data('panel');
            }).get();
        }

        function send(action) {
            if (sending) {
                waiting = action;
                return;
            }

            sending = true;

            var payload = { app: app };

            if (action === 'tssg_dashboard_order') {
                payload.order = keys();
            }

            TSSGAjax.post(action, payload)
                .done(function (d) {
                    custom = !!d.custom;
                    offerReset();
                })
                .always(function () {
                    var next = waiting;

                    sending = false;
                    waiting = '';

                    if (next !== '') send(next);
                });
        }

        // -- Moving

        TSSGLineItems.bindDragDrop($list, {
            rowSelector:    PANEL,
            handleSelector: '.tssg-dashboard-panel__grip',
            scopeFor:       function () { return $list; },
            onReorder:      function () { send('tssg_dashboard_order'); },
        });

        // Reset hides itself, so focus moves on to Done beside it.
        $reset.on('click', function () {
            var rows = $list.children(PANEL).get().sort(function (a, b) {
                return $(a).data('default') - $(b).data('default');
            });

            $list.append(rows);
            custom = false;
            offerReset();
            $toggle[0].focus();

            send('tssg_dashboard_order_reset');
        });
    });

})(jQuery);
