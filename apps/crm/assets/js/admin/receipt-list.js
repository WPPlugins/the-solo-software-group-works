// assets/js/admin/receipt-list.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Receipt list page enhancements.
 *
 * Handles bulk resend of receipt notifications for selected
 * receipts. Same pattern as sent-log-list.js.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal
 */

jQuery(function ($) {
    'use strict';

    var $table = $('#tssg-list-table');
    if (!$table.length) return;

    var $tbody   = $table.find('#the-list');
    var $bulkBar = $('#bulk-actions-bar');

    $(document).on('click', '.bulk-btn-resend-receipt', function () {
        var ids = [];
        $tbody.find('input[type="checkbox"]:checked').each(function () {
            var id = parseInt($(this).val() || $(this).closest('tr').data('id'), 10);
            if (id) ids.push(id);
        });
        if (!ids.length) return;

        TSSGAjax.confirmThen({
            title:        'Resend Receipts',
            message:      'Resend ' + ids.length + ' receipt'
                          + (ids.length > 1 ? 's' : '')
                          + '? Each will be emailed again to the client.',
            confirmLabel: 'Resend',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            var $btn   = $('.bulk-btn-resend-receipt');
            var $label = $btn.find('.bulk-btn-label');
            $btn.prop('disabled', true);
            window.TSSGAjax.busyLabel($label, 'Sending...');

            TSSGAjax.post('tssg_bulk_resend_receipt', { ids: ids }, { silentFail: true })
                .done(function (d) {
                    $tbody.find('input[type="checkbox"]').prop('checked', false);
                    $('#select-all').prop('checked', false);

                    $bulkBar.fadeOut(300, function () {
                        $label.text('Resend Receipt');
                        $btn.prop('disabled', false);
                    });

                    var msg = d.sent + ' sent';
                    if (d.failed)  msg += ', ' + d.failed  + ' failed';
                    if (d.skipped) msg += ', ' + d.skipped + ' skipped';

                    TSSGModal.alert({ title: 'Done', message: msg });
                })
                .fail(function (res, textStatus) {
                    var msg = textStatus === 'error'
                        ? TSSGAjax.message(res, 'Resend failed.')
                        : 'Could not reach the server.';
                    TSSGModal.alert({
                        title:   textStatus === 'error' ? 'Error' : 'Network Error',
                        message: msg,
                    });
                    $label.text('Resend Receipt');
                    $btn.prop('disabled', false);
                });
        });
    });
});
