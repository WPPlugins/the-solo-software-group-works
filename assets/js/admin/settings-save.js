// assets/js/admin/settings-save.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Settings autosave -- wires [data-autosave-key] elements to
 * SettingsSaveHandler.
 *
 * All save logic, AJAX transport, and UI feedback live in
 * save-core.js. Setting validators live in settings-validation.js.
 *
 * Load order:
 *   tssg-validation
 *   tssg-save-core
 *   tssg-settings-validation
 *   tssg-settings-save
 *
 * POST params sent to SettingsSaveHandler:
 *   action  tssg_autosave_setting
 *   key     data-autosave-key attribute
 *   value   current field value
 */

jQuery(function ($) {
    'use strict';

    if (!window.TSSGSave) return;

    TSSGSave.bindSaveListeners({
        selector:   '[data-autosave-key]',
        ajaxAction: 'tssg_autosave_setting',

        buildPayload: function ($field) {
            return {
                key:   $field.data('autosave-key'),
                value: TSSGSave.getFieldValue($field),
            };
        },

        // Validation key = full setting key (e.g. 'email_from_address').
        // Matches how settings-validation.js registers by full key.
        getFieldKey: function ($field) {
            return $field.data('autosave-key');
        },
    });
});
