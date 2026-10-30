// assets/js/admin/actions-pill.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Actions pill: scroll shortcut to the edit page's Actions panel.
 *
 * The panel is whichever sidebar panel declares itself the actions
 * anchor, so the pill works for any module without knowing their
 * per-module panel ids. Pages with no such panel drop the pill
 * rather than offering a jump to nowhere.
 *
 * The button ships hidden so it never flashes on a page that turns
 * out to have no anchor; this reveals it once one is found. CSS
 * owns the breakpoint, so the pill stays out of the way on desktop
 * where the sidebar is already beside the form.
 *
 * Requires: jQuery
 */

jQuery(function ($) {
    'use strict';

    var $pill = $('#tssg-actions-pill');
    if (!$pill.length) return;

    var $anchor = $('[data-actions-anchor]').first();
    if (!$anchor.length) {
        $pill.remove();
        return;
    }

    $pill.prop('hidden', false);

    /**
     * Height of the sticky header, so the panel lands below it
     * rather than behind it. The header's own top offset already
     * accounts for the WP admin bar.
     */
    function stickyOffset() {
        var $header = $('#tssg-admin-header');
        if (!$header.length) return 0;

        return $header.outerHeight() + (parseInt($header.css('top'), 10) || 0);
    }

    $pill.on('click', function () {
        $('html, body').animate({
            scrollTop: $anchor.offset().top - stickyOffset() - 12,
        }, 300);
    });
});
