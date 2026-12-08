// assets/js/admin/validation.js
// Copyright © 2026 The Solo Software Group

/**
 * The Solo Software Group Works Pro — Frontend Validation Engine
 *
 * Registration-based. Common validators (email, phone, fax, ein, notes)
 * are built in. Page/module-specific validators are registered externally
 * via TSSGValidation.register().
 *
 * Public API (window.TSSGValidation):
 *
 *   register(fieldName, fn)       Register a validator for a field
 *   validateField(fieldName, value)
 *     -> null                      No rule registered -- passes to backend
 *     -> { valid: true }
 *     -> { valid: false, message, level: 'error'|'warning'|'info' }
 *
 *   showFieldError($field, result)   Inject/update .field-message under input
 *   clearFieldError($field)          Remove validation state from field
 *   showFieldWarning($field, msg)    Non-blocking amber message
 *
 *   pass()                           Return a passing result object
 *   fail(message, level?)            Return a failing result object
 *   warn(message)                    Return a warning result object
 */

(function (window, $) {
    'use strict';

    // ── Registry ─────────────────────────────────────────────────────────────

    const _validators = {};

    function register(fieldName, fn) {
        _validators[fieldName] = fn;
    }

    // ── Result helpers (exported so external validators can use them) ─────────

    const pass = ()                         => ({ valid: true });
    const fail = (message, level = 'error') => ({ valid: false, message, level });
    const warn = (message)                  => ({ valid: false, message, level: 'warning' });

    // ── Shared utility ────────────────────────────────────────────────────────

    const isEmpty = (value) =>
        value === null || value === undefined || String(value).trim() === '';

    // ── Built-in common validators ────────────────────────────────────────────
    //
    // These cover fields shared across multiple modules.
    // Module-specific validators are registered in their own JS files.

    register('email', (value) => {
        if (isEmpty(value)) return pass(); // nullable

        const pattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
        return pattern.test(String(value).trim())
            ? pass()
            : fail('Please enter a valid email address.');
    });

    register('phone', (value) => {
        if (isEmpty(value)) return pass(); // nullable

        const digits = String(value).replace(/\D+/g, '');

        if (digits.length < 10) return fail('Phone number must contain at least 10 digits.');
        if (digits.length > 15) return fail('Phone number is too long.');

        return pass();
    });

    register('fax', (value) => {
        if (isEmpty(value)) return pass(); // nullable

        const digits = String(value).replace(/\D+/g, '');

        if (digits.length < 10) return fail('Fax number must be 10-15 digits.');
        if (digits.length > 15) return fail('Fax number must be 10-15 digits.');

        return pass();
    });

    register('ein_tin', (value) => {
        if (isEmpty(value)) return pass(); // nullable

        const digits = String(value).replace(/\D+/g, '');

        if (digits.length !== 9) {
            return warn('EIN/TIN typically has exactly 9 digits -- saved anyway.');
        }

        return pass();
    });

    register('notes', (value) => {
        if (isEmpty(value)) return pass();

        return String(value).length > 10000
            ? fail('Notes may not exceed 10,000 characters.')
            : pass();
    });

    // ── Dispatcher ───────────────────────────────────────────────────────────

    /**
     * Run frontend validation for a field.
     *
     * @param  {string} fieldName  data-field value
     * @param  {*}      value      current field value (pre-sanitize on frontend)
     * @returns null | { valid, message?, level? }
     */
    function validateField(fieldName, value) {
        const validator = _validators[fieldName];
        return validator ? validator(value) : null; // null = no rule, pass to backend
    }

    // ── DOM Error Display ─────────────────────────────────────────────────────

    /**
     * The element that holds a field and its message: a model field's
     * .field, or a settings row's .setting-field cell, whose
     * components draw no .field (validation.css styles both). Looking
     * for .field alone left every refusal on a settings tab unsaid.
     *
     * @param {jQuery} $field
     */
    function wrapOf($field) {
        return $field.closest('.field, .setting-field');
    }

    /**
     * Inject or update the .field-message element under a field.
     * Matches the SSR markup shape from field.blade.php.
     *
     * @param {jQuery} $field  The input/textarea/select element
     * @param {object} res     { valid: false, message, level }
     */
    function showFieldError($field, res) {
        const $wrap    = wrapOf($field);
        const level    = res.level || 'error';
        const msgClass = 'field-message field-message--' + level;

        $field
            .removeClass('input-error input-warning input-info')
            .addClass('input-' + level);

        $wrap
            .removeClass('has-error has-warning has-info')
            .addClass('has-' + level);

        let $msg = $wrap.find('.field-message');

        if ($msg.length) {
            $msg.attr('class', msgClass).text(res.message);
        } else {
            $('<span>')
                .attr({ class: msgClass, role: 'alert' })
                .text(res.message)
                .appendTo($wrap);
        }
    }

    /**
     * Remove all validation state from a field and its wrapper.
     *
     * @param {jQuery} $field
     */
    function clearFieldError($field) {
        const $wrap = wrapOf($field);

        $field.removeClass('input-error input-warning input-info');
        $wrap.removeClass('has-error has-warning has-info');
        $wrap.find('.field-message').remove();
    }

    /**
     * Show a non-blocking warning (save still proceeds).
     *
     * @param {jQuery} $field
     * @param {string} message
     */
    function showFieldWarning($field, message) {
        showFieldError($field, { valid: false, message, level: 'warning' });
    }

    // ── Public API ────────────────────────────────────────────────────────────

    window.TSSGValidation = {
        register,
        validateField,
        showFieldError,
        clearFieldError,
        showFieldWarning,
        pass,
        fail,
        warn,
    };

}(window, jQuery));
