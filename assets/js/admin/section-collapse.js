// assets/js/admin/section-collapse.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Collapse / expand behavior for the shared Section
 * component when it's rendered with collapsible=true.
 *
 * The blade marks collapsible sections with the class
 * `is-collapsible`. Initial expansion state is set by
 * the controller passing `is-expanded` or `is-collapsed`
 * via the section's class attribute. If neither is
 * present on a collapsible section, defaults to expanded.
 *
 * Click anywhere in the section header (excluding nested
 * controls) toggles the state. Chevron rotation is pure
 * CSS based on the section's class.
 *
 * Delegated handler so dynamically added sections work.
 */

jQuery(function ($) {
    'use strict';

    // Initial state: any collapsible section without an
    // explicit class lands as expanded
    $('.section.is-collapsible').each(function () {
        var $s = $(this);
        if (!$s.hasClass('is-expanded') && !$s.hasClass('is-collapsed')) {
            $s.addClass('is-expanded');
        }
    });

    $(document).on('click', '.section.is-collapsible > .section-header', function (e) {
        if ($(e.target).closest('button, input, select, textarea, a').length) {
            return;
        }

        var $section = $(this).closest('.section');
        var collapsed = $section.hasClass('is-collapsed');

        $section
            .toggleClass('is-collapsed', !collapsed)
            .toggleClass('is-expanded', collapsed);
    });

});
