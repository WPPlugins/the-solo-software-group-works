// assets/js/admin/model-save.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Model field autosave -- wires [data-field] elements to
 * ModelSaveHandler.
 *
 * All save logic, AJAX transport, UI feedback, and validation
 * integration live in save-core.js (TSSGSave). This file is the
 * configuration layer: which selector to watch, which action to
 * call, and how to build the POST payload for the page's model.
 *
 * Title auto-update: every successful model save returns the
 * authoritative title from the backend. If it differs from the
 * current header, the header updates without a reload.
 *
 * Status auto-update: ModelSaveHandler returns the current
 * status after every save. If setAutoFields() triggered a
 * transition (e.g. proposal auto-revised from sent), all status
 * badges update without a reload.
 *
 * Draft promotion: ModelSaveHandler returns is_draft after every
 * save. When a record graduates (is_draft transitions to false),
 * any elements with the .tssg-draft-gate class are revealed. A page
 * that drew a gate hidden began as a draft, so the first save can be
 * the one that graduates it (an item needs its name and nothing
 * else).
 *
 * Load order:
 *   tssg-validation
 *   tssg-save-core
 *   tssg-model-save
 *
 * POST params sent to ModelSaveHandler:
 *   action       tssg_autosave_field
 *   model_class  #model-class hidden input
 *   model_id     #model-id    hidden input
 *   field        data-field attribute
 *   value        current field value
 */

jQuery(function ($) {
    'use strict';

    if (!window.TSSGSave) return;

    // Track draft state so we can detect the promotion transition.
    var wasDraft = $('.tssg-draft-gate[hidden]').length ? true : null;

    // One save at a time, in the order made, on the turn the
    // record's lines share: each save reads the record before it
    // writes, so the second of two overlapping saves would decide
    // the draft's promotion, the title and the totals on a record
    // that lacks the first.
    // A part of the page that writes another record names it on its
    // own scope (data-model-scope: the email modal's draft) and binds
    // its own saves, so its fields are not the page's.
    TSSGSave.bindSaveListeners({
        selector:   '[data-field]:not([data-model-scope] [data-field])',
        ajaxAction: 'tssg_autosave_field',
        serial:     'record',

        buildPayload: function ($field) {
            return {
                model_class: $('#model-class').val(),
                model_id:    $('#model-id').val(),
                field:       $field.data('field'),
                value:       TSSGSave.getFieldValue($field),
            };
        },

        // Validation key = the field name (data-field). Matches
        // how TSSGValidation.register('email', ...) is keyed.
        getFieldKey: function ($field) {
            return $field.data('field');
        },
    });

    // -- Header / status / draft sync after each save

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || !data.responseData) return;

        // Line item saves are handled by line-items-core.js, and a
        // field of another record's scope says nothing of this one.
        if (data.$field && data.$field.data('li-field')) return;
        if (data.$field && data.$field.closest('[data-model-scope]').length) return;

        // Title auto-update. Only ModelSaveHandler sends title.
        var title = data.responseData.title;
        if (title !== undefined) {
            var display = title || 'New Record';

            // The text span only, so the title's icon stays.
            var $header = $('.tssg-context-title-text');
            if ($header.length && $header.text() !== display) {
                $header.text(display);
            }

            // header.js reads via .data() cache, so write via .data()
            // not .attr().
            $('#tssg-header-trash-btn').data('title', display);

            // Mirror the authoritative title into the title field while
            // it is still empty, so the field fills the moment the
            // header does. An empty field means the user has not typed
            // their own title, so this never clobbers a manual entry.
            if (title) {
                var $titleField = $('[data-field="title"]');
                if ($titleField.length
                    && !$titleField.is(':focus')
                    && ($titleField.val() || '').trim() === ''
                ) {
                    $titleField.val(title);
                }
            }
        }

        // Status auto-update.
        if (data.responseData.status) {
            updateStatusBadges(data.responseData.status);
        }

        // Draft promotion: reveal gated UI when record graduates.
        var isDraft = data.responseData.is_draft;
        if (isDraft !== undefined && isDraft !== null) {
            if (wasDraft === true && isDraft === false) {
                $('.tssg-draft-gate[hidden]').prop('hidden', false);
            }
            wasDraft = isDraft;
        }
    });

    /**
     * Repaint every status badge on the page to a new status.
     * Works for any module using the tssg-badge-status-{status}
     * pattern.
     */
    function updateStatusBadges(status) {
        var label = status.charAt(0).toUpperCase() + status.slice(1);

        $('[class*="tssg-badge-status-"]').each(function () {
            var $badge  = $(this);
            var current = $badge.text().trim().toLowerCase();

            if (current !== status) {
                $badge.attr('class', 'tssg-badge tssg-badge-status-' + status).text(label);
            }
        });
    }
});
