// assets/js/admin/queue-list.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Queue tab (Logs hub) enhancements.
 *
 * Handles bulk cancel of selected scheduled sends. Only
 * pending rows can be cancelled; the server skips anything
 * already sent, processing, or cancelled and reports the
 * count. On close the list refreshes in place via
 * tssg:list-refresh so cancelled rows leave the live queue
 * without a page reload.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal
 */

jQuery(function ($) {
    'use strict';

    var $table = $('#tssg-list-table');
    if (!$table.length) return;

    var $tbody   = $table.find('#the-list');
    var $bulkBar = $('#bulk-actions-bar');

    $(document).on('click', '.bulk-btn-cancel-queue', function () {
        var ids = [];
        $tbody.find('input[type="checkbox"]:checked').each(function () {
            var id = parseInt($(this).val() || $(this).closest('tr').data('id'), 10);
            if (id) ids.push(id);
        });
        if (!ids.length) return;

        TSSGAjax.confirmThen({
            title:        'Cancel Scheduled Send',
            message:      'Cancel ' + ids.length + ' scheduled message'
                          + (ids.length > 1 ? 's' : '')
                          + "? They won't be sent. This can't be undone.",
            confirmLabel: 'Cancel Send' + (ids.length > 1 ? 's' : ''),
            cancelLabel:  'Keep',
            confirmClass: 'tssg-modal-btn-danger',
        }, function () {
            var $btn   = $('.bulk-btn-cancel-queue');
            var $label = $btn.find('.bulk-btn-label');
            $btn.prop('disabled', true);
            window.TSSGAjax.busyLabel($label, 'Cancelling...');

            TSSGAjax.post('tssg_bulk_cancel_queue', { ids: ids }, { silentFail: true })
                .done(function (d) {
                    $tbody.find('input[type="checkbox"]').prop('checked', false);
                    $('#select-all').prop('checked', false);

                    $bulkBar.fadeOut(300, function () {
                        $label.text('Cancel Send');
                        $btn.prop('disabled', false);
                    });

                    var cancelled = parseInt(d.cancelled, 10) || 0;
                    var skipped   = parseInt(d.skipped, 10) || 0;

                    var msg = cancelled + ' cancelled';
                    if (skipped) {
                        msg += ', ' + skipped
                             + ' skipped (already sent, processing, or cancelled)';
                    }

                    TSSGModal.alert({
                        title:   'Cancel Complete',
                        message: msg,
                        onClose: function () { $(document).trigger('tssg:list-refresh'); },
                    });
                })
                .fail(function (res, textStatus) {
                    var msg = textStatus === 'error'
                        ? TSSGAjax.message(res, 'Cancel failed. Try again.')
                        : 'Could not reach the server.';
                    TSSGModal.alert({
                        title:   textStatus === 'error' ? 'Error' : 'Network Error',
                        message: msg,
                    });
                    $label.text('Cancel Send');
                    $btn.prop('disabled', false);
                });
        });
    });
});
