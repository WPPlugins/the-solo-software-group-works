// assets/js/admin/view-refresh-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGViewRefresh - region-based partial refresh.
 *
 * Replaces full-page reloads after same-page actions. A handler
 * returns a map of { selector: html } where each selector points
 * at a stable wrapper element on the page. The inner html of each
 * wrapper is swapped, then a `tssg:view-refreshed` event fires so
 * stateful widgets inside the swapped regions can re-initialize.
 *
 * Contract:
 *   - Each region selector MUST resolve to a wrapper that persists
 *     across refreshes (the wrapper itself is never replaced, only
 *     its contents). Missing selectors are skipped, so a region
 *     that is empty server-side simply clears.
 *   - The server payload shape is { regions: { selector: html } }.
 *     TSSGAjax delivers res.data as the first done() argument, so
 *     the regions live at data.regions.
 *
 * Public API (window.TSSGViewRefresh):
 *   refresh(action, payload, opts)   POST then swap; returns the
 *                                    TSSGAjax thenable for chaining
 *   swap(regions)                    swap a { selector: html } map
 *                                    directly (no request)
 *
 * Requires: jQuery, TSSGAjax
 */

(function (window, $) {
    'use strict';

    var Ajax = window.TSSGAjax;

    /**
     * Swap the inner html of every region wrapper in the map.
     * Wrappers absent from the DOM are skipped.
     */
    function swap(regions) {
        if (!regions) return;
        Object.keys(regions).forEach(function (selector) {
            var $wrap = $(selector);
            if ($wrap.length) {
                $wrap.html(regions[selector]);
            }
        });
    }

    /**
     * POST an action, swap the returned regions, then announce the
     * refresh. Callers chain .done/.fail/.always on the returned
     * thenable for follow-up (closing a modal, restoring a button).
     * The internal done runs first, so re-init handlers see fresh
     * DOM before any caller callback.
     */
    function refresh(action, payload, opts) {
        var thenable = Ajax.post(action, payload || {}, opts || {});

        thenable.done(function (data) {
            swap(data && data.regions);
            $(document).trigger('tssg:view-refreshed', [data || {}]);
        });

        return thenable;
    }

    window.TSSGViewRefresh = {
        refresh: refresh,
        swap:    swap,
    };

}(window, jQuery));
