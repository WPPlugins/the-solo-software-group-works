// assets/js/admin/notifier-maintenance.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Revert-all control on Settings > Communication.
 *
 * Confirms, then restores every stock notifier still in the table
 * to its shipped content. Destructive to edits and not undoable,
 * so it is one of the few places that keeps a confirm.
 *
 * Requires: jQuery, TSSGAjax
 */

(function (window, $) {
    'use strict';

    $(document).on('click', '#tssg-revert-stock-notifiers', function () {
        var $btn = $(this);

        TSSGAjax.confirmThen({
            title:        'Revert Stock Notifiers',
            message:      'Restore every stock notifier to the content it shipped'
                          + ' with. Any wording you have changed on them is lost.'
                          + ' Notifiers you created yourself are not touched.',
            confirmLabel: 'Revert All',
            confirmClass: 'tssg-modal-btn-warning',
        }, function () {
            TSSGAjax.withBusy($btn, 'Reverting...', function () {
                return TSSGAjax.post('tssg_reset_all_defaults', {}, {
                    errorFallback: 'Could not revert the stock notifiers.',
                })
                    .done(function (d) {
                        TSSGModal.alert({
                            title:   'Revert Complete',
                            message: d.message || 'Stock notifiers reverted.',
                        });
                    });
            });
        });
    });

})(window, jQuery);
