// assets/js/admin/invoice-list.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Invoice list page enhancements.
 *
 * Handles:
 *   - Bulk consolidate action (validates same-client,
 *     eligible statuses, confirm dialog, AJAX)
 *
 * Hooks tssg:selection-changed fired by updateBulkBar
 * in paginated-search.js. On success the server returns a
 * redirect to the new consolidated invoice; if it does not,
 * the list refreshes in place via tssg:list-refresh rather
 * than reloading the page.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, tssgInvoiceList
 */

jQuery(function ($) {
    'use strict';

    var $table   = $('#tssg-list-table');
    var $bulkBar = $('#bulk-actions-bar');
    var $tbody   = $table.find('#the-list');
    var config   = window.tssgInvoiceList || {};

    if (!$table.length) {
        return;
    }

    // Eligible statuses for consolidation
    var ELIGIBLE = ['unsent', 'sent', 'viewed', 'partial'];

    /**
     * Get checked row data: id, client_id, status.
     */
    function getCheckedRows() {
        var rows = [];

        $tbody.find('input[type="checkbox"]:checked').each(function () {
            var $row = $(this).closest('tr');
            rows.push({
                id:       String($(this).val() || $row.data('id')),
                clientId: String($row.data('client-id') || ''),
                status:   String($row.data('status') || ''),
            });
        });

        return rows;
    }

    /**
     * Update consolidate button visibility and state
     * based on current selection.
     */
    function adjustBulkButtons() {
        var $consolidateBtn = $bulkBar.find('.bulk-btn-consolidate');
        if (!$consolidateBtn.length) return;

        var rows = getCheckedRows();

        // Need 2+ selected
        if (rows.length < 2) {
            $consolidateBtn.prop('disabled', true);
            $consolidateBtn.find('.bulk-btn-label').text('Consolidate');
            return;
        }

        // All must be same client
        var clientIds = [];
        var allEligible = true;

        for (var i = 0; i < rows.length; i++) {
            if (clientIds.indexOf(rows[i].clientId) === -1) {
                clientIds.push(rows[i].clientId);
            }
            if (ELIGIBLE.indexOf(rows[i].status) === -1) {
                allEligible = false;
            }
        }

        var sameClient = clientIds.length === 1 && clientIds[0] !== '';

        if (sameClient && allEligible) {
            $consolidateBtn.prop('disabled', false);
            $consolidateBtn.find('.bulk-btn-label').text('Consolidate (' + rows.length + ')');
        } else {
            $consolidateBtn.prop('disabled', true);
            if (!sameClient) {
                $consolidateBtn.find('.bulk-btn-label').text('Consolidate (mixed clients)');
            } else {
                $consolidateBtn.find('.bulk-btn-label').text('Consolidate (ineligible)');
            }
        }
    }

    // Hook selection changes
    $bulkBar.on('tssg:selection-changed', adjustBulkButtons);

    // -- Consolidate button click

    $bulkBar.on('click', '.bulk-btn-consolidate', function () {
        if ($(this).prop('disabled')) return;

        var rows = getCheckedRows();
        var ids  = rows.map(function (r) { return r.id; });
        if (ids.length < 2) return;

        TSSGAjax.confirmThen({
            title:        'Consolidate Invoices',
            message:      'Merge ' + ids.length + ' invoices into one new invoice? '
                          + 'The originals will be marked as superseded. '
                          + 'Any existing payments will be transferred.',
            confirmLabel: 'Consolidate',
        }, function () {
            var $btn   = $bulkBar.find('.bulk-btn-consolidate');
            var $label = $btn.find('.bulk-btn-label');
            $btn.prop('disabled', true);
            window.TSSGAjax.busyLabel($label, 'Consolidating...');

            TSSGAjax.post('tssg_list_bulk_consolidate', { ids: ids }, {
                errorTitle:    'Consolidation Failed',
                errorFallback: 'An error occurred.',
            })
                .done(function (d) {
                    if (d.redirect_url) {
                        window.location.href = d.redirect_url;
                        return;
                    }
                    $label.text('Consolidate');
                    $btn.prop('disabled', false);
                    $(document).trigger('tssg:list-refresh');
                })
                .fail(function () {
                    $btn.prop('disabled', false);
                    $label.text('Consolidate');
                });
        });
    });
});
