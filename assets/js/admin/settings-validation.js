// assets/js/admin/settings-validation.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Settings-specific frontend validators.
 *
 * Registers by full autosave key (data-autosave-key OR
 * data-user-setting-key), NOT by field name. This is the
 * critical difference from model field validators which use
 * data-field.
 *
 * Runs after validation.js (engine) via dependency chain.
 * Add new setting key validators here as settings expand.
 */

(function () {
    'use strict';

    const V = window.TSSGValidation;

    if (!V) {
        console.warn('[settings-validation] TSSGValidation engine not found.');
        return;
    }

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    const validateEmail = (value) => {
        if (!value || !value.trim()) return V.pass();
        return emailPattern.test(value.trim())
            ? V.pass()
            : V.fail('Please enter a valid email address.');
    };

    const validatePhone = (value) => {
        if (!value || !value.trim()) return V.pass();
        const digits = String(value).replace(/\D+/g, '');
        if (digits.length < 10) return V.fail('Phone number must contain at least 10 digits.');
        if (digits.length > 15) return V.fail('Phone number is too long.');
        return V.pass();
    };

    const validateUrl = (value) => {
        if (!value || !value.trim()) return V.pass();
        try {
            new URL(value.trim());
            return V.pass();
        } catch {
            return V.fail('Please enter a valid URL.');
        }
    };

    const validatePercentage = (value) => {
        if (value === '' || value === null) return V.pass();
        const n = parseFloat(value);
        if (isNaN(n) || n < 0 || n > 100) return V.fail('Must be between 0 and 100.');
        return V.pass();
    };

    const validateMaxLength = (max, label) => (value) => {
        if (!value) return V.pass();
        if (String(value).length > max) {
            return V.fail((label || 'This field') + ' may not exceed ' + max + ' characters.');
        }
        return V.pass();
    };

    // -- Company

    V.register('company_phone',    validatePhone);
    V.register('company_logo_url', validateUrl);

    // -- Company address

    V.register('company_street',  validateMaxLength(255, 'Street address'));
    V.register('company_city',    validateMaxLength(100, 'City'));
    V.register('company_state',   validateMaxLength(100, 'State / Province'));
    V.register('company_zip',     validateMaxLength(20,  'Postal code'));

    V.register('company_country', (value) => {
        if (!value) return V.pass();
        if (value.length !== 2) return V.fail('Please select a valid country from the list.');
        return V.pass();
    });

    // -- Communication

    V.register('email_from_address', validateEmail);
    V.register('email_reply_to',     validateEmail);

    // -- Billing

    V.register('tax_rate',           validatePercentage);

    // -- Integrations

    // Stored formatted like every other phone field; MmsService
    // normalizes to E.164 at send time.
    V.register('twilio_from_phone', validatePhone);

    // -- User tab (per-user CRM settings, routed through
    //              user-settings-save.js + UserSettingsSaveHandler)

    V.register('user_email',     validateEmail);
    V.register('user_phone',     validatePhone);
    V.register('user_photo_url', validateUrl);
    V.register('user_display_name', validateMaxLength(100, 'Display name'));

}());
