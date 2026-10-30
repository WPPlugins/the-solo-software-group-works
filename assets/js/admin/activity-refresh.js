// assets/js/admin/activity-refresh.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Shared activity panel refresh.
 *
 * Exposes window.TSSGActivity.refresh() for any JS that needs to update
 * the sidebar activity timeline after an action completes, without a
 * full page reload.
 *
 * Reads model-class and model-id from #tssg-activity-panel data attrs.
 * Replaces the entire panel with fresh server-rendered HTML.
 *
 * Optional dependency for consumer scripts: graceful no-op when the
 * panel isn't on the page.
 *
 * Requires: jQuery, TSSGAjax, TSSGListOps
 */

(function ($) {
    'use strict';

    window.TSSGActivity = {

        /**
         * Fetch and replace the activity panel.
         * @param {function} callback  Optional, fires after replace
         */
        refresh: function (callback) {
            const $panel     = $('#tssg-activity-panel');
            const modelClass = $panel.data('model-class');
            const modelId    = $panel.data('model-id');

            if (!modelClass || !modelId) return;

            TSSGListOps.activityRefresh(modelClass, modelId)
                .done(function (data) {
                    if (!data || !data.html) return;

                    $('#tssg-activity-panel').replaceWith(data.html);

                    if (typeof callback === 'function') callback();
                });
        }
    };

    // Bridge the documented `tssg:activity-refresh` event to refresh().
    $(document)
        .off('tssg:activity-refresh.tssgActivity')
        .on('tssg:activity-refresh.tssgActivity', function () {
            window.TSSGActivity.refresh();
        });

})(jQuery);
