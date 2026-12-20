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
 * The section's title is made a button, so the section
 * opens from a keyboard and says whether it is open
 * (aria-expanded) to a reader who does not see the chevron.
 *
 * A script that opens or folds a section itself calls
 * window.TSSGSection.open($section) or .fold($section),
 * which keep the title's state true.
 *
 * Delegated handler so dynamically added sections work. A
 * script that draws sections after the page has loaded (a
 * conversation on the Mail page) calls
 * window.TSSGSection.ready($root), which dresses each one
 * as the page's own were. A press on a header triggers
 * tssg:section-toggle on the section with whether it is now
 * open, for a page that keeps the person's choice (the Mail
 * page's sender card, MAIL.md decision 162); a script's own
 * open and fold trigger nothing.
 */

jQuery(function ($) {
    'use strict';

    // The title's words become the button that toggles the section.
    function dress($section) {
        var $title = $section.children('.section-header').find('.section-title').first();

        if ($title.length && !$title.children('.section-title-toggle').length) {
            $title.wrapInner('<button type="button" class="section-title-toggle"></button>');
        }
    }

    function set($section, open) {
        dress($section);
        $section
            .toggleClass('is-collapsed', !open)
            .toggleClass('is-expanded', open)
            .children('.section-header').find('.section-title-toggle')
            .attr('aria-expanded', open ? 'true' : 'false');
    }

    // Initial state: any collapsible section without an
    // explicit class lands as expanded
    function ready($root) {
        $root.find('.section.is-collapsible').addBack('.section.is-collapsible').each(function () {
            var $s = $(this);

            set($s, !$s.hasClass('is-collapsed'));
        });
    }

    ready($(document.body));

    $(document).on('click', '.section.is-collapsible > .section-header', function (e) {
        // A control in the header is its own press; the title's
        // button is the toggle itself.
        if ($(e.target).closest('button, input, select, textarea, a').not('.section-title-toggle').length) {
            return;
        }

        var $section = $(this).closest('.section');
        var open     = $section.hasClass('is-collapsed');

        set($section, open);
        $section.trigger('tssg:section-toggle', [open]);
    });

    window.TSSGSection = {
        open: function ($section) { set($section, true); },
        fold: function ($section) { set($section, false); },
        ready: ready,
    };

});
