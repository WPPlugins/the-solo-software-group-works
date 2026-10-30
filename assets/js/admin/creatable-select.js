// assets/js/admin/creatable-select.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Creatable select handler.
 *
 * When a select has a "__new__" option and the user picks it, swap to
 * a text input for free-text entry. Cancel button sits inside the input
 * (field-input-wrap pattern matching input-clear.js).
 *
 * Guard: strip data-field from the select BEFORE blur can fire, so
 * save-core never sees the literal "__new__" value. The text input
 * gets data-field immediately but its original-value is seeded empty
 * so save-core's blur handler skips the save until the user types.
 *
 * Requires: jQuery
 */

(function ($) {
    'use strict';

    // Track last real value per select for cancel-restore.
    $(document).on('change', 'select[data-field]', function () {
        var val = $(this).val();
        if (val !== '__new__') $(this).data('last-value', val);
    });

    // Switch to text input on "Add New"
    $(document).on('change', 'select', function () {
        if ($(this).val() !== '__new__') return;

        var $select = $(this);
        var $wrap   = $select.closest('.field').find('.tssg-creatable-wrap');
        if (!$wrap.length) return;

        var fieldName = $select.attr('data-field');
        var $input    = $wrap.find('.tssg-creatable-input');

        // Strip data-field first so blur never sends "__new__"
        $select.removeAttr('data-field');
        $select.val('').hide();

        $input.attr('data-field', fieldName);
        $input.data('original-value', '');

        $wrap.css('display', 'flex');

        // Small delay so blur from select settles
        setTimeout(function () { $input.focus(); }, 20);
    });

    // Cancel: revert to select
    $(document).on('click', '.tssg-creatable-cancel', function (e) {
        e.preventDefault();

        var $wrap   = $(this).closest('.tssg-creatable-wrap');
        var $field  = $wrap.closest('.field');
        var $select = $field.find('select');
        var $input  = $wrap.find('.tssg-creatable-input');

        var fieldName = $input.attr('data-field');
        var prevVal   = $select.data('last-value') || '';

        $input.removeAttr('data-field');
        $select.attr('data-field', fieldName);

        $select.val(prevVal);
        $input.val('');

        $wrap.hide();
        $select.show();
    });

    // Prevent mousedown from stealing focus
    $(document).on('mousedown', '.tssg-creatable-cancel', function (e) {
        e.preventDefault();
    });

})(jQuery);
