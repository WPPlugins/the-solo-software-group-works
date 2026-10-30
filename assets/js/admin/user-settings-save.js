// assets/js/admin/user-settings-save.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Per-user settings autosave -- wires [data-user-setting-key]
 * elements on the User tab to UserSettingsSaveHandler.
 *
 * Same shape as settings-save.js: thin wrapper around save-core.js
 * with a different selector and AJAX action.
 *
 * Load order:
 *   tssg-validation
 *   tssg-save-core
 *   tssg-settings-validation
 *   tssg-user-settings-save
 *
 * POST params sent to UserSettingsSaveHandler:
 *   action  tssg_autosave_user_setting
 *   key     data-user-setting-key attribute
 *   value   current field value
 */

jQuery(function ($) {
    'use strict';

    if (!window.TSSGSave) return;

    TSSGSave.bindSaveListeners({
        selector:   '[data-user-setting-key]',
        ajaxAction: 'tssg_autosave_user_setting',

        buildPayload: function ($field) {
            return {
                key:   $field.data('user-setting-key'),
                value: TSSGSave.getFieldValue($field),
            };
        },

        // Validation key = full user setting key (e.g. 'user_email').
        getFieldKey: function ($field) {
            return $field.data('user-setting-key');
        },
    });
});
