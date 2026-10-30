// assets/js/admin/list-tabs.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Live tab badge refresh for tabbed list pages.
 *
 * The per-tab badges in the list nav are independent of the per-view
 * counts in the meta-row (All / Drafts / Trash). paginated-search.js
 * owns the view counts and fires tssg:view-counts-updated after every
 * list mutation; this file listens and re-fetches the tab counts.
 *
 * Each tab link carries its own data-model-class so the server can key
 * the response by tab slug. The map is built from the DOM once on load.
 * A nav whose tabs carry no model class (the logs hub) is left alone,
 * since there is nothing to count against, as is one carrying only
 * pills.
 *
 * Noop on pages without a list nav.
 *
 * Requires: jQuery, TSSGAjax, TSSGListOps
 */

jQuery(function ($) {
    'use strict';

    const $tabsNav = $('.tssg-list-nav');
    if (!$tabsNav.length) return;

    // Collect { tabKey: ModelClass } from the DOM.
    const tabModels = {};
    $tabsNav.find('.tssg-list-tab').each(function () {
        const $tab       = $(this);
        const key        = $tab.data('tab');
        const modelClass = $tab.data('model-class');

        if (key && modelClass) tabModels[key] = modelClass;
    });

    if (!Object.keys(tabModels).length) return;

    function refreshTabCounts() {
        TSSGListOps.tabCounts(tabModels).done(function (counts) {
            $.each(counts, function (key, count) {
                $tabsNav
                    .find('.tssg-list-tab[data-tab="' + key + '"]')
                    .find('.tssg-list-tab-count')
                    .text(count);
            });
        });
    }

    // paginated-search.js fires this after every delete / restore / hard-delete.
    $(document).on('tssg:view-counts-updated', refreshTabCounts);
});
