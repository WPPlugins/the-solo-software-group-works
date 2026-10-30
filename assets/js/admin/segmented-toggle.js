// assets/js/admin/segmented-toggle.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Segmented toggle behavior.
 *
 * On segment click:
 *   1. Mark the clicked segment active (visual)
 *   2. Update aria-checked state
 *   3. Set the hidden save-target input's value
 *   4. Fire 'change' on the hidden input so save-core
 *      picks it up and runs the standard autosave path
 *
 * The save-target input is found by reading the group's
 * `data-toggle-name` (the field name) and `data-toggle-attr`
 * (the data attribute carrying that name on the input).
 * Default toggle-attr is `field` -- matches every page-level
 * caller. Per-row callers pass a distinct attr (e.g.
 * `question-field`) so the row's own TSSGSave listener picks
 * up the change instead of the page-level model-save listener.
 *
 * Delegated handler so dynamically inserted toggles work.
 */

jQuery(function ($) {
    'use strict';

    $(document).on('click', '.tssg-segmented-toggle__option', function () {
        var $btn   = $(this);
        var $group = $btn.closest('.tssg-segmented-toggle');

        var name = $group.data('toggle-name');
        var attr = $group.data('toggle-attr') || 'field';

        var $field = $group.siblings(
            'input[data-' + attr + '="' + name + '"]'
        );

        if (!$field.length) return;

        var newValue = String($btn.data('toggle-value'));
        var oldValue = String($field.val());

        if (newValue === oldValue) {
            return;
        }

        // Update visual state
        $group.find('.tssg-segmented-toggle__option').each(function () {
            var $opt    = $(this);
            var isMatch = String($opt.data('toggle-value')) === newValue;

            $opt.toggleClass('is-active', isMatch);
            $opt.attr('aria-checked', isMatch ? 'true' : 'false');
        });

        // Update hidden input and fire change for save-core
        $field.val(newValue).trigger('change');

        // Swap per-option hints, when the component rendered any
        $group.siblings('[data-toggle-hint]').each(function () {
            var $hint = $(this);
            $hint.toggle(String($hint.data('toggle-hint')) === newValue);
        });
    });

});
