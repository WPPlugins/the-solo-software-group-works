// assets/js/admin/preset-apply.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Apply-preset bar: one-shot prefill with 5-second undo.
 *
 * Selecting a preset applies it straight away in gap-fill mode:
 * empty fields are filled, existing values kept, and a 5-second
 * undo toast appears after reload. No upfront confirm, since undo
 * already covers a mistaken pick.
 *
 * Conflicts on line items / tasks return {conflict: true} from the
 * server, opening a Replace/Append/Skip modal chain that re-POSTs
 * with the chosen mode. That decision still requires the modal: a
 * conflict means existing items would be affected.
 *
 * The undo payload is stashed in sessionStorage before reload and
 * read back on the next page render. A 10-second staleness window
 * covers slow reloads; the user-facing 5-second window is the toast
 * timer.
 *
 * Apply and undo are direct writes, so each registers with
 * TSSGSave.track(): Done or the back link pressed while one is out
 * waits for it.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, TSSGToast; TSSGSave where
 * loaded
 */

(function ($) {
    'use strict';

    var STORAGE_KEY  = 'tssg_preset_undo';
    var RELOAD_GRACE = 10000;  // ms between apply-stash and toast-render

    function tracked(request) {
        return (window.TSSGSave && TSSGSave.track) ? TSSGSave.track(request) : request;
    }

    // ==================================================================
    // APPLY (from the dropdown on a fresh record)
    // ==================================================================

    $(document).on('change', '.tssg-apply-preset-select', function () {
        var $sel     = $(this);
        var presetId = parseInt($sel.val(), 10);
        if (!presetId) return;

        var $bar = $sel.closest('.tssg-apply-preset-bar');
        var ctx  = readContext($bar);
        if (!ctx) return;

        doApply(presetId, $sel, ctx, 'gap');
    });

    // Retire the bar the moment manual content appears, so it doesn't
    // linger until the next reload. li-added bubbles up from the line
    // item section. Applying a preset reloads, so this only fires for
    // hand-added line items.
    $(document).on('tssg:li-added', function () {
        $('.tssg-apply-preset-bar').stop(true, true).slideUp(150);
    });

    function doApply(presetId, $sel, ctx, conflictMode) {
        $sel.prop('disabled', true);

        tracked(TSSGAjax.post('tssg_preset_apply', {
            record_class:  ctx.recordClass,
            record_id:     ctx.recordId,
            preset_id:     presetId,
            conflict_mode: conflictMode,
        }, { errorTitle: 'Apply Failed' }))
            .done(function (d) {
                if (d.conflict) {
                    $sel.prop('disabled', false);
                    showConflictModal(presetId, $sel, ctx, d);
                    return;
                }
                stashUndoPayload(ctx, d);
                window.location.reload();
            })
            .fail(function () {
                $sel.prop('disabled', false);
                resetSelect($sel);
            });
    }

    // ==================================================================
    // CONFLICT MODAL CHAIN (Replace / Append / Skip)
    // ==================================================================

    function showConflictModal(presetId, $sel, ctx, data) {
        var conflicts = data.conflicts || {};
        var parts     = [];

        if (conflicts.items) {
            parts.push(
                'This record has ' + conflicts.items.existing_count
                + ' line item' + (conflicts.items.existing_count !== 1 ? 's' : '')
                + ' and the preset has ' + conflicts.items.preset_count + '.'
            );
        }
        if (conflicts.tasks) {
            parts.push(
                'This record has ' + conflicts.tasks.existing_count
                + ' task' + (conflicts.tasks.existing_count !== 1 ? 's' : '')
                + ' and the preset has ' + conflicts.tasks.preset_count + '.'
            );
        }

        TSSGModal.confirm({
            title:        'Items Already Exist',
            message:      parts.join(' ') + '\n\nReplace current items with preset items?',
            confirmLabel: 'Replace',
            cancelLabel:  'Other Options',
            confirmClass: 'tssg-modal-btn-warning',
            onConfirm:    function () { doApply(presetId, $sel, ctx, 'replace'); },
            onCancel:     function () {
                TSSGModal.confirm({
                    title:        'Items Already Exist',
                    message:      'Append preset items after the current items?',
                    confirmLabel: 'Append',
                    cancelLabel:  'Skip Items',
                    confirmClass: 'tssg-modal-btn-primary',
                    onConfirm:    function () { doApply(presetId, $sel, ctx, 'append'); },
                    onCancel:     function () { doApply(presetId, $sel, ctx, 'skip'); },
                });
            },
        });
    }

    // ==================================================================
    // HELPERS
    // ==================================================================

    function readContext($bar) {
        if (!$bar || !$bar.length) return null;
        var id  = parseInt($bar.data('record-id'), 10);
        var cls = $bar.data('record-class');
        if (!id || !cls) return null;
        return { recordId: id, recordClass: cls };
    }

    function resetSelect($sel) {
        $sel.val('');
        var $input = $sel.closest('.searchable-wrap').find('.searchable-input');
        if ($input.length) $input.val('');
    }

    // ==================================================================
    // STASH + RETRIEVE UNDO PAYLOAD
    // ==================================================================

    function stashUndoPayload(ctx, data) {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                recordClass:   ctx.recordClass,
                recordId:      ctx.recordId,
                presetName:    data.preset_name || 'Preset',
                filled:        data.filled        || [],
                reseeded:      data.reseeded      || [],
                line_item_ids: data.line_item_ids || [],
                task_ids:      data.task_ids      || [],
                stashedAt:     Date.now(),
            }));
        } catch (e) { /* incognito quota */ }
    }

    function retrieveUndoPayload() {
        var raw;
        try { raw = sessionStorage.getItem(STORAGE_KEY); }
        catch (e) { return null; }
        if (!raw) return null;

        try { sessionStorage.removeItem(STORAGE_KEY); }
        catch (e) { /* ignore */ }

        var payload;
        try { payload = JSON.parse(raw); }
        catch (e) { return null; }

        if (!payload.stashedAt || Date.now() - payload.stashedAt > RELOAD_GRACE) {
            return null;
        }
        return payload;
    }

    // ==================================================================
    // UNDO TOAST (on page load, if payload present for this record)
    // ==================================================================

    $(function () {
        var payload = retrieveUndoPayload();
        if (!payload) return;

        var $anyBar = $('.tssg-apply-preset-bar').first();
        if ($anyBar.length) {
            var cls = $anyBar.data('record-class');
            var id  = parseInt($anyBar.data('record-id'), 10);
            if (cls && id && (cls !== payload.recordClass || id !== payload.recordId)) {
                return;
            }
        }

        TSSGToast.undo({
            message: 'Applied "' + payload.presetName + '"',
            onUndo:  function ($toast) { doUndo(payload, $toast); },
        });
    });

    function doUndo(payload, $toast) {
        tracked(TSSGAjax.post('tssg_preset_undo', {
            record_class:  payload.recordClass,
            record_id:     payload.recordId,
            filled:        payload.filled,
            reseeded:      payload.reseeded || [],
            line_item_ids: payload.line_item_ids,
            task_ids:      payload.task_ids,
        }, { errorTitle: 'Undo Failed' }))
            .done(function () { window.location.reload(); })
            .always(function () { $toast.remove(); });
    }

})(jQuery);
