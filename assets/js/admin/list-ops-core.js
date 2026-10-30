// assets/js/admin/list-ops-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGListOps - centralized list mutation operations.
 *
 * Consolidates trash, restore, hard-delete, view-count, tab-count,
 * activity-refresh, and dismiss flows that were previously duplicated
 * across paginated-search.js, edit-trash-banner.js, header.js,
 * list-tabs.js, activity-refresh.js, and dismissible.js.
 *
 * Every method routes through TSSGAjax, so nonces resolve through
 * the central tssgNonces map and errors bubble through the standard
 * error display.
 *
 * Public API (window.TSSGListOps):
 *
 *   softDelete(modelClass, ids)            thenable
 *   hardDelete(modelClass, ids)            thenable
 *   restore(modelClass, ids, opts)         thenable, opts.flash leaves a notice
 *   viewCounts(modelClass)                 thenable, payload = counts map
 *   tabCounts(tabModelsMap)                thenable, payload = counts map
 *   activityRefresh(modelClass, modelId)   thenable, payload.html
 *   dismiss(key)                           thenable
 *
 * Convenience modal wrappers (open TSSGModal.confirm then run):
 *
 *   confirmAndDelete(modelClass, ids, viewMode)   default mode -> soft, drafts/trash -> hard
 *   confirmAndHardDelete(modelClass, ids)
 *
 * Returns the TSSGAjax thenable so callers can chain .done/.fail.
 *
 * Requires: jQuery, TSSGAjax (which requires TSSGModal)
 */

(function (window, $) {
    'use strict';

    var Ajax = window.TSSGAjax;

    // -- Bare AJAX operations

    function softDelete(modelClass, ids) {
        return Ajax.post('tssg_list_bulk_delete', {
            model_class: modelClass,
            ids:         normalizeIds(ids),
        });
    }

    function hardDelete(modelClass, ids) {
        return Ajax.post('tssg_list_hard_delete', {
            model_class: modelClass,
            ids:         normalizeIds(ids),
        });
    }

    /**
     * Single-record soft delete (default view's row-delete button).
     * Uses tssg_list_delete action vs bulk's tssg_list_bulk_delete.
     */
    function softDeleteOne(modelClass, id) {
        return Ajax.post('tssg_list_delete', {
            model_class: modelClass,
            id:          id,
        });
    }

    /**
     * Restore soft-deleted records.
     *
     * opts.flash asks the server to leave a one-shot notice behind.
     * List callers update in place and report with a toast, so they
     * leave it off; edit-page callers reload and would lose a toast
     * with the page, so they set it and the notice survives the trip.
     */
    function restore(modelClass, ids, opts) {
        var payload = {
            model_class: modelClass,
            ids:         normalizeIds(ids),
        };

        if (opts && opts.flash) {
            payload.flash = 1;
        }

        return Ajax.post('tssg_list_restore', payload);
    }

    function viewCounts(modelClass) {
        return Ajax.post('tssg_list_counts', {
            model_class: modelClass,
        }, { silentFail: true });
    }

    function tabCounts(tabModelsMap) {
        return Ajax.post('tssg_list_tab_counts', {
            tabs: JSON.stringify(tabModelsMap || {}),
        }, { silentFail: true });
    }

    function activityRefresh(modelClass, modelId) {
        return Ajax.post('tssg_activity_refresh', {
            model_class: modelClass,
            model_id:    modelId,
        }, { silentFail: true });
    }

    function dismiss(key) {
        return Ajax.post('tssg_dismiss', { key: key }, { silentFail: true });
    }

    // -- Modal-confirm wrappers

    /**
     * Mode-aware delete: default view soft-deletes, drafts/trash hard-delete.
     * `viewMode` is the active list view ('default' | 'drafts' | 'trash').
     *
     * Always routes to the bulk endpoint regardless of count -- the bulk
     * endpoint accepts an ids[] array of any size and matches the original
     * bulk-bar behavior.
     */
    function confirmAndDelete(modelClass, ids, viewMode) {
        var arr    = normalizeIds(ids);
        var isHard = (viewMode === 'trash' || viewMode === 'drafts');
        var count  = arr.length;
        var noun   = count === 1 ? 'this item' : count + ' selected item(s)';

        return Ajax.confirmPost({
            title:        isHard ? 'Delete Permanently' : 'Move to Trash',
            message:      isHard
                ? 'Permanently delete ' + noun + '? This cannot be undone.'
                : 'Move ' + noun + ' to Trash?',
            confirmLabel: isHard ? 'Delete Forever' : 'Move to Trash',
            confirmClass: isHard ? 'tssg-modal-btn-danger' : 'tssg-modal-btn-warning',
        }, isHard ? 'tssg_list_hard_delete' : 'tssg_list_bulk_delete', {
            model_class: modelClass,
            ids:         arr,
        });
    }

    /**
     * Force hard delete with confirm. Used by the trash banner where
     * the view-mode dance doesn't apply.
     */
    function confirmAndHardDelete(modelClass, ids) {
        var arr  = normalizeIds(ids);
        var noun = arr.length === 1 ? 'this record' : arr.length + ' selected item(s)';

        return Ajax.confirmPost({
            title:        'Delete Permanently',
            message:      'Permanently delete ' + noun + '? This cannot be undone.',
            confirmLabel: 'Delete Forever',
            confirmClass: 'tssg-modal-btn-danger',
        }, 'tssg_list_hard_delete', {
            model_class: modelClass,
            ids:         arr,
        });
    }

    // -- Helpers

    function normalizeIds(ids) {
        if (Array.isArray(ids)) return ids;
        if (ids === null || ids === undefined || ids === '') return [];
        return [ids];
    }

    window.TSSGListOps = {
        softDelete:          softDelete,
        softDeleteOne:       softDeleteOne,
        hardDelete:          hardDelete,
        restore:             restore,
        viewCounts:          viewCounts,
        tabCounts:           tabCounts,
        activityRefresh:     activityRefresh,
        dismiss:             dismiss,
        confirmAndDelete:    confirmAndDelete,
        confirmAndHardDelete: confirmAndHardDelete,
    };

}(window, jQuery));
