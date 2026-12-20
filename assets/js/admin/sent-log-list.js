// assets/js/admin/sent-log-list.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Sent log list page enhancements.
 *
 * Handles bulk resend of selected log entries with a
 * "Sending..." state and a success summary. On close the list
 * refreshes in place via tssg:list-refresh rather than reloading.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal
 */

jQuery(function ($) {
    'use strict';

    var $table   = $('#tssg-list-table');
    if (!$table.length) return;

    var $tbody   = $table.find('#the-list');
    var $bulkBar = $('#bulk-actions-bar');

    $(document).on('click', '.bulk-btn-resend', function () {
        var $checked = $tbody.find('input[type="checkbox"]:checked');
        var ids = [];
        $checked.each(function () {
            var id = parseInt($(this).val() || $(this).closest('tr').data('id'), 10);
            if (id) ids.push(id);
        });
        if (!ids.length) return;

        TSSGAjax.confirmThen({
            title:        'Resend Messages',
            message:      'Resend ' + ids.length + ' message'
                          + (ids.length > 1 ? 's' : '')
                          + '? Each will be delivered again to the original recipient.',
            confirmLabel: 'Resend',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            var $btn   = $('.bulk-btn-resend');
            var $label = $btn.find('.bulk-btn-label');
            $btn.prop('disabled', true);
            window.TSSGAjax.busyLabel($label, 'Sending...');

            TSSGAjax.post('tssg_bulk_resend', { ids: ids }, { silentFail: true })
                .done(function (d) {
                    $tbody.find('input[type="checkbox"]').prop('checked', false);
                    $('#select-all').prop('checked', false);

                    $bulkBar.fadeOut(300, function () {
                        $label.text('Resend');
                        $btn.prop('disabled', false);
                    });

                    // The server's sentence: the counts, then why a
                    // resend failed, which nothing else on the page says.
                    TSSGModal.alert({
                        title:   'Resend Complete',
                        message: d.message,
                        onClose: function () { $(document).trigger('tssg:list-refresh'); },
                    });
                })
                .fail(function (res, textStatus) {
                    var msg = textStatus === 'error'
                        ? TSSGAjax.message(res, 'Resend failed. Try again.')
                        : 'Could not reach the server.';
                    TSSGModal.alert({
                        title:   textStatus === 'error' ? 'Error' : 'Network Error',
                        message: msg,
                    });
                    $label.text('Resend');
                    $btn.prop('disabled', false);
                });
        });
    });
});
