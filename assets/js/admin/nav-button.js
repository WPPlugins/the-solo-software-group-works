// assets/js/admin/nav-button.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Native-button navigation.
 *
 * Buttons carrying data-nav-href navigate on click. Exists so
 * page-to-page controls can be real button elements: the
 * engine paints its own press highlight on anchors that no
 * CSS property suppresses, while native buttons are immune.
 *
 * Requires: jQuery
 */

(function (window, $) {
    'use strict';

    $(document).on('click', '[data-nav-href]', function () {
        var href = $(this).attr('data-nav-href') || '';

        if (href) {
            window.location.href = href;
        }
    });

}(window, jQuery));
