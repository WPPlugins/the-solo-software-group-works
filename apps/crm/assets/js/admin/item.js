// assets/js/admin/item.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The item page (CRM_V2.md, section 12), on top of the standard
 * autosave. An item is a draft until it has a name: a detail saved
 * without one shows the banner and a warning on the Name field, and
 * the save that names the item clears both and retitles the page.
 * The vendor page's arrangement, without its discard prompt: an
 * unnamed item is purged with every other abandoned draft.
 *
 * A save of a named item is an Edited row in its log, so the
 * Activity panel is asked for again after each one.
 *
 * A save that normalised what was typed answers with what the item
 * holds (stored, from core's autosave): a rate typed 19.999 is kept
 * as 20.00 and a name loses its stray spaces. The field takes the
 * stored text once the person has left it, so the page never shows
 * a figure the item does not hold.
 *
 * Requires: jQuery, TSSGValidation (optional), TSSGActivity (optional)
 */

jQuery(function ($) {
    'use strict';

    var $banner = $('#tssg-item-unnamed');
    if (!$banner.length) return;

    var $name   = $('[data-field="name"]');
    var isDraft = String($banner.data('draft')) === '1';

    // The page is registered as Edit Item; a draft reads New Item
    // until it is named, as the header already does.
    if (isDraft) document.title = document.title.replace('Edit Item', 'New Item');

    function nameEmpty() {
        return String($name.val() || '').trim() === '';
    }

    function warn() {
        $banner.prop('hidden', false);
        if (window.TSSGValidation) window.TSSGValidation.showFieldWarning($name, 'Add a name to keep this item.');
    }

    function settle() {
        isDraft = false;
        $banner.prop('hidden', true);
        if (window.TSSGValidation) window.TSSGValidation.clearFieldError($name);
        document.title = document.title.replace('New Item', 'Edit Item');
    }

    /**
     * Put what the item holds into a text field the save changed. A
     * field the person is still in is left alone and takes the text
     * when they leave it, unless they typed again first. A stored
     * zero in the Rate reads blank, as the page draws it.
     */
    function showStored($field, stored, typed) {
        if (!$field.is('input[type="text"], textarea')) return;

        var text = stored;
        if ($field.data('field') === 'default_rate' && parseFloat(stored || '0') === 0) text = '';

        if (!$field.is(':focus')) {
            if ($field.val() === typed) $field.val(text);
            return;
        }

        $field.one('blur.tssgItemStored', function () {
            if ($field.val() === typed) $field.val(text);
        });
    }

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || !data.$field) return;

        if (data.responseData && typeof data.responseData.stored === 'string') {
            showStored(data.$field, data.responseData.stored, String(data.value == null ? '' : data.value));
        }

        if (!isDraft || (data.responseData && data.responseData.is_draft === false)) {
            $(document).trigger('tssg:activity-refresh');
        }

        if (!isDraft) return;

        if (data.responseData && data.responseData.is_draft === false) {
            settle();
            return;
        }

        if (data.$field.data('field') !== 'name' && nameEmpty()) warn();
    });
});
