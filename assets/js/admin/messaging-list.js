// assets/js/admin/messaging-list.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Messaging list page enhancements.
 *
 * Handles:
 *   - Hide delete X on system template rows
 *     (initial + paginated via MutationObserver)
 *   - Override bulk button visibility based on
 *     system vs custom row selection
 *   - Smart trash: on mixed selections, only sends
 *     custom IDs. Removes trashed rows from DOM,
 *     keeps system rows selected, refreshes bar.
 *   - Smart reset: on mixed selections, only sends
 *     system IDs. Keeps custom rows selected,
 *     refreshes bar.
 *   - Bulk reset AJAX
 *
 * Hooks tssg:selection-changed fired by updateBulkBar
 * in paginated-search.js — covers all selection paths
 * including .prop('checked') from row taps.
 *
 * Requires: jQuery, TSSGModal, tssgMessagingList, tssgAjax
 */

jQuery(function ($) {
    'use strict';

    var $table   = $('#tssg-list-table');
    var $bulkBar = $('#bulk-actions-bar');
    var $tbody   = $table.find('#the-list');
    var config   = window.tssgMessagingList || {};

    if (!$table.length) {
        return;
    }

    // ── System template IDs ───────────────────────────────────────────

    var systemIds = [];
    try {
        systemIds = JSON.parse(
            $table.attr('data-system-ids') || '[]'
        );
    } catch (e) {
        systemIds = [];
    }

    function isSystem(id) {
        return systemIds.indexOf(String(id)) !== -1;
    }

    /**
     * Split checked rows into system and custom arrays.
     * All IDs returned as strings for consistent comparison.
     */
    function getCheckedSplit() {
        var system = [];
        var custom = [];

        $tbody.find('input[type="checkbox"]:checked').each(function () {
            var id = String(
                $(this).val() || $(this).closest('tr').data('id')
            );

            if (isSystem(id)) {
                system.push(id);
            } else {
                custom.push(id);
            }
        });

        return { system: system, custom: custom };
    }

    /**
     * Update the bulk bar to reflect a known remaining count.
     * Bypasses DOM counting to avoid fadeOut race conditions.
     */
    function updateBarWithCount(count) {
        $('#selected-count .count-number').text(count);

        if (count > 0) {
            $bulkBar.css('display', 'flex');
        } else {
            $bulkBar.hide();
        }

        $bulkBar.trigger('tssg:selection-changed');
    }

    /**
     * Refresh tab counts via AJAX.
     */
    function refreshTabCounts() {
        $.post(ajaxurl, {
            action:      'tssg_list_counts',
            nonce:       (window.tssgNonces || {}).tssg_list_counts || '',
            model_class: $table.data('model-class'),
        }, function (res) {
            if (!res.success) return;
            $.each(res.data, function (mode, count) {
                $('.tab-count[data-mode="' + mode + '"]')
                    .text('(' + count + ')');
            });
        });
    }

    /**
     * Update the "Showing X of Y" results text.
     */
    function updateResultsDisplay() {
        var shown = $tbody.find('tr[data-id]').length;
        var $counts = $('#results-count strong');
        if ($counts.length >= 1) {
            $counts.first().text(shown);
        }
    }


    // ── System row guards ─────────────────────────────────────────────

    function guardSystemRows($scope) {
        if (!systemIds.length) {
            return;
        }

        systemIds.forEach(function (id) {
            $scope.find('tr[data-id="' + id + '"]')
                .find('.row-delete-btn')
                .remove();
        });
    }

    guardSystemRows($tbody);

    if ($tbody.length && window.MutationObserver) {
        var observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                if (!m.addedNodes.length) {
                    return;
                }

                var $added = $(m.addedNodes).filter('tr[data-id]');
                if ($added.length) {
                    guardSystemRows($added.parent());
                }
            });
        });

        observer.observe($tbody[0], { childList: true });
    }


    // ── Bulk button labels & visibility ───────────────────────────────

    function adjustBulkButtons() {
        var mode = $bulkBar.attr('data-view-mode') || 'default';

        var $resetBtn   = $bulkBar.find('.bulk-btn-reset-stock');
        var $trashBtn   = $bulkBar.find('.bulk-btn-delete');
        var $resetLabel = $resetBtn.find('.bulk-btn-label');
        var $trashLabel = $trashBtn.find('.bulk-btn-label');

        if (mode !== 'default') {
            $resetBtn.hide();
            return;
        }

        var split = getCheckedSplit();

        if (!split.system.length && !split.custom.length) {
            return;
        }

        if (split.system.length && !split.custom.length) {
            $trashBtn.hide();
            $resetBtn.show();
            $resetLabel.text('Reset to Default');

        } else if (split.custom.length && !split.system.length) {
            $trashBtn.show();
            $resetBtn.hide();
            $trashLabel.text('Move to Trash');

        } else {
            $trashBtn.show();
            $resetBtn.show();
            $trashLabel.text('Trash (' + split.custom.length + ')');
            $resetLabel.text('Reset (' + split.system.length + ')');
        }
    }

    $bulkBar.on('tssg:selection-changed', adjustBulkButtons);


    // ── Smart trash ───────────────────────────────────────────────────

    $bulkBar.on('click', '.bulk-btn-delete', function (e) {
        if (!systemIds.length) {
            return; // no system IDs, let parent handle
        }

        e.stopImmediatePropagation();
        e.preventDefault();

        var split = getCheckedSplit();

        if (!split.custom.length) {
            return;
        }

        var msg = 'Move ' + split.custom.length
            + ' custom notifier'
            + (split.custom.length > 1 ? 's' : '')
            + ' to Trash?';

        if (split.system.length) {
            msg += ' ' + split.system.length
                + ' system notifier'
                + (split.system.length > 1 ? 's' : '')
                + ' will be skipped.';
        }

        // Capture count before async
        var remainingCount = split.system.length;

        TSSGAjax.confirmThen({
            title:        'Move to Trash',
            message:      msg,
            confirmLabel: 'Move to Trash',
            confirmClass: 'tssg-modal-btn-warning',
        }, function () {
            TSSGAjax.post('tssg_list_bulk_delete', {
                model_class: $table.data('model-class'),
                ids:         split.custom,
            }, { errorFallback: 'Failed to trash. Try again.' })
                .done(function () {
                    split.custom.forEach(function (id) {
                        $('tr[data-id="' + id + '"]').fadeOut(300, function () {
                            $(this).remove();
                        });
                    });
                    setTimeout(function () {
                        updateBarWithCount(remainingCount);
                        updateResultsDisplay();
                        refreshTabCounts();
                    }, 350);
                });
        });
    });


    // ── Bulk reset handler ────────────────────────────────────────────

    $(document).on('click', '.bulk-btn-reset-stock', function () {
        var split = getCheckedSplit();

        if (!split.system.length || !window.TSSGModal) {
            return;
        }

        var msg = 'Reset ' + split.system.length
            + ' system notifier'
            + (split.system.length > 1 ? 's' : '')
            + ' to stock content? Your edits will be lost.';

        if (split.custom.length) {
            msg += ' ' + split.custom.length
                + ' custom notifier'
                + (split.custom.length > 1 ? 's' : '')
                + ' will be skipped.';
        }

        // Capture count before async
        var remainingCount = split.custom.length;

        TSSGAjax.confirmThen({
            title:        'Reset to Default',
            message:      msg,
            confirmLabel: 'Reset',
            confirmClass: 'tssg-modal-btn-warning',
        }, function () {
            TSSGAjax.post('tssg_bulk_reset_default', {
                ids: split.system.map(function (id) { return parseInt(id, 10); }),
            }, { errorFallback: 'Reset failed.' })
                .done(function () {
                    split.system.forEach(function (id) {
                        $('tr[data-id="' + id + '"]').find('input[type="checkbox"]')
                            .prop('checked', false);
                    });
                    if (remainingCount > 0) {
                        updateBarWithCount(remainingCount);
                    } else {
                        $bulkBar.hide();
                        $('#select-all').prop('checked', false);
                    }
                });
        });
    });

});
