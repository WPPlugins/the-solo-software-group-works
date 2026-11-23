// assets/js/admin/item-accounts.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Income account panel on the CRM's item page
 * (modules/reports.md 4): a Works Admin picks the income account a
 * line picked from the item posts to, and the choice saves as it is
 * made. The select is not one of the page's autosave fields, so this
 * is its only save. A refusal puts the select back on what the
 * server holds.
 *
 * Requires: jQuery, TSSGAjax; TSSGSearchable and TSSGToast (optional)
 */

jQuery(function ($) {
    'use strict';

    var $panel  = $('#tssg-item-accounts-panel');
    var $select = $panel.find('select[name="income_account_id"]');
    if (!$select.length) return;

    var saved = String($select.val() || '');

    $select.on('change', function () {
        var value = String($select.val() || '');
        if (value === saved) return;

        window.TSSGAjax.post('tssg_af_item_account_save', {
            item_id:           $panel.data('model-id'),
            income_account_id: value,
        }).done(function (d) {
            saved = value;

            $panel.find('[data-item-account-line]').text(d.line || '');
            $panel.find('[data-item-account-note]').text(d.note || '').prop('hidden', !d.note);

            if (window.TSSGToast && d.message) window.TSSGToast.show({ message: d.message });
        }).fail(function () {
            $select.val(saved);
            if (window.TSSGSearchable) window.TSSGSearchable.refresh($select);
        });
    });
});
