// assets/js/admin/textarea.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Textarea buttons - clear and revert.
 *
 * Clear empties the field. Revert restores the persisted value (data-original
 * attribute, refreshed from successful save events) and force-saves so the
 * empty/changed state persists.
 *
 * Updates button visibility on input and after each successful save.
 *
 * Requires: jQuery
 */

jQuery(function ($) {
    'use strict';

    function updateTextareaButtons($textarea) {
        const original   = $textarea.data('original') ?? '';
        const current    = $textarea.val();

        $textarea.siblings('.textarea-clear').toggle(current.length > 0);
        $textarea.siblings('.textarea-revert').toggle(current !== original);
    }

    const SELECTOR = 'textarea.autosave-field, textarea.autosave-setting';

    $(document).on('input', SELECTOR, function () {
        updateTextareaButtons($(this));
    });

    $(document).on('click', '.textarea-clear', function () {
        const $textarea = $(this).siblings('textarea');
        $textarea.val('').trigger('input');
    });

    $(document).on('click', '.textarea-revert', function () {
        const $textarea = $(this).siblings('textarea');
        $textarea.val($textarea.data('original') ?? '').trigger('input');
        $(document).trigger('tssg:force-save', [$textarea]);
    });

    // Prevent blur on textarea when these buttons are mousedowned
    $(document).on('mousedown', '.textarea-revert, .textarea-clear', function (e) {
        e.preventDefault();
    });

    // tssg:field-saved fires with { field, value, addressId, $field }
    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || !data.$field || !data.$field.jquery) return;
        if (!data.$field.is('textarea')) return;
        data.$field.data('original', data.value);
        updateTextareaButtons(data.$field);
    });

    // Initial state
    $(SELECTOR).each(function () {
        updateTextareaButtons($(this));
    });
});
