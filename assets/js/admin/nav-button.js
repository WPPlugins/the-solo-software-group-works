// assets/js/admin/nav-button.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Native-button navigation.
 *
 * Buttons carrying data-nav-href navigate on click. Exists for the
 * one control that navigates and must also be disabled, which an
 * anchor cannot express; every other page-to-page control is an
 * anchor whose class declares --tssg-shape and --tssg-fg
 * (components.css, Anchor controls).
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
