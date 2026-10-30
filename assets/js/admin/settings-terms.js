// assets/js/admin/settings-terms.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Type-specific terms disclosures on Settings > Documents.
 *
 * Each block is collapsed to a "+ Add X-specific terms" toggle. Opening
 * reveals the field and a trash control; trashing clears the field
 * (which autosaves an empty value, so the document falls back to the
 * general terms) and collapses back to the toggle. Blocks with content
 * are server-rendered open.
 *
 * Clearing reuses the standard settings autosave: emptying the textarea
 * and firing change is picked up by settings-save.js via the
 * [data-autosave-key] hook.
 *
 * Requires: jQuery
 */

(function ($) {
    'use strict';

    $(document).on('click', '.tssg-terms-disclosure-toggle', function (e) {
        e.preventDefault();
        $(this).closest('.tssg-terms-disclosure')
            .addClass('is-open')
            .find('textarea').trigger('focus');
    });

    $(document).on('click', '.tssg-terms-disclosure-remove', function () {
        var $block = $(this).closest('.tssg-terms-disclosure');
        var $field = $block.find('textarea');

        if ($field.val() !== '') {
            $field.val('').trigger('input').trigger('change');
        }

        $block.removeClass('is-open');
    });

})(jQuery);
