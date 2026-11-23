// assets/js/admin/address-save.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Address field autosave -- wires [data-address-field] elements
 * to AddressSaveHandler.
 *
 * All save logic, AJAX transport, and UI feedback live in
 * save-core.js. Address validators and the country/state cascade
 * live in address-validation.js. This file is the payload
 * builder for the address-specific AJAX action.
 *
 * Address identity resolves server-side through the parent
 * model: parent_class + parent_id -> parent->address(type) ->
 * Address record.
 *
 * Load order:
 *   tssg-validation
 *   tssg-searchable-select
 *   tssg-save-core
 *   tssg-address-validation
 *   tssg-address-save
 *
 * POST params sent to AddressSaveHandler:
 *   action        tssg_autosave_address
 *   parent_class  #model-class hidden input
 *   parent_id     #model-id hidden input
 *   address_type  data-address-type on .address-block__fields
 *   field         data-address-field attribute
 *   value         current field value
 */

jQuery(function ($) {
    'use strict';

    if (!window.TSSGSave) return;

    // On the record's turn (save-core.js, serial), with the record's
    // own fields and its contacts.
    TSSGSave.bindSaveListeners({
        selector:   '[data-address-field]',
        ajaxAction: 'tssg_autosave_address',
        serial:     'record',

        buildPayload: function ($field) {
            return {
                parent_class: $('#model-class').val(),
                parent_id:    $('#model-id').val(),
                address_type: $field.closest('[data-address-type]').data('address-type'),
                field:        $field.data('address-field'),
                value:        TSSGSave.getFieldValue($field),
            };
        },

        // Validation key = short field name (street, city, etc.)
        // registered in address-validation.js.
        getFieldKey: function ($field) {
            return $field.data('address-field');
        },
    });
});
