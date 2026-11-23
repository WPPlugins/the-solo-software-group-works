// assets/js/admin/contact-save.js
// Copyright © 2026 The Solo Software Group

/**
 * Contact field autosave -- wires [data-contact-field] to ContactHandler::save().
 *
 * Uses the consolidated tssg_contact action with action_type='save'.
 */

jQuery(function ($) {
    'use strict';

    if (!window.TSSGSave) {
        console.error('[contact-save.js] TSSGSave not found.');
        return;
    }

    // On the record's turn (save-core.js, serial): a contact's save
    // can promote its client, which a save of the client's own field
    // running beside it would decide on a row without this one.
    TSSGSave.bindSaveListeners({
        selector:   '[data-contact-field]',
        ajaxAction: 'tssg_contact',
        serial:     'record',

        buildPayload: function ($field) {
            return {
                action_type: 'save',
                contact_id:  $field.data('contact-id'),
                field:       $field.data('contact-field'),
                value:       TSSGSave.getFieldValue($field),
            };
        },

        getFieldKey: function ($field) {
            return $field.data('contact-field');
        },
    });
});
