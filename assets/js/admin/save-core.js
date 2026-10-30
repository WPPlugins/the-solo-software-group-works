// assets/js/admin/save-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGSave -- shared save utilities for all autosave modules.
 *
 * Single source of truth for the save lifecycle, AJAX transport,
 * and UI feedback. model-save.js, address-save.js, settings-save.js,
 * and user-settings-save.js are thin wrappers that call
 * TSSGSave.bindSaveListeners() with their own selector and payload
 * builder.
 *
 * Public API (window.TSSGSave):
 *   bindSaveListeners(config)              Wire blur/input/change/force
 *   performSave(action, payload, $field)   AJAX + response handling;
 *                                          returns the request's promise,
 *                                          tracked (see whenIdle)
 *   showSavedFlash($field)                 Green dot flash on the label
 *   showError($field, res)                 Inject or update .field-message
 *   clearError($field)                     Remove validation state
 *   getFieldValue($field)                  Checkbox -> 0/1, else trimmed string
 *   shouldAutosave($field)                 True for supported input types
 *   whenIdle()                             Send every pending debounced save
 *                                          now; returns a jQuery promise
 *                                          that resolves once no tracked
 *                                          request is in flight and no hold
 *                                          is open. Done and the back link
 *                                          wait on it before they navigate
 *   track(promise)                         Count a write this file did not
 *                                          start (a status change, a preset,
 *                                          a schedule change) until it
 *                                          settles; returns the promise.
 *                                          Call it as the request starts:
 *                                          TSSGAjax's thenable never runs a
 *                                          callback added after it settled
 *   hold()                                 Keep whenIdle() waiting with no
 *                                          request in flight, e.g. while a
 *                                          confirm decides whether a write
 *                                          happens; returns a release
 *                                          function, safe to call twice
 *
 * tssg:field-saved event shape:
 *   $(document).trigger('tssg:field-saved', [{
 *     field, value, addressId, $field, responseData
 *   }])
 *
 * bindSaveListeners config:
 *   selector     CSS selector for autosave fields
 *   ajaxAction   wp_ajax action name
 *   buildPayload ($field) -> plain object merged into POST body
 *   getFieldKey  ($field) -> string for TSSGValidation lookup
 *   serial       optional; true sends this binding's saves one at a
 *                time, in the order they were made. For fields that
 *                save into one stored array, where two overlapping
 *                requests would each write back the other's old
 *                value. Each payload is still built when its field
 *                changes.
 *
 * Requires:
 *   tssg-ajax-core     (window.TSSGAjax)
 *   tssg-validation    (window.TSSGValidation)
 *   tssg-input-format  (window.TSSGFormat, for money comparisons)
 */

(function (window, $) {
    'use strict';

    var AUTOSAVE_INPUT_TYPES = [
        'text', 'email', 'url', 'tel', 'number',
        'search', 'password', 'date', 'hidden',
    ];
    var DEBOUNCE_MS = 3000;
    var FLASH_MS    = 380;

    // Idle state, shared by every binding on the page: requests in
    // flight, open holds, whenIdle() promises still waiting, and each
    // binding's pending debounce, keyed by binding.
    var inFlight = 0;
    var holds    = 0;
    var waiters  = [];
    var flushes  = {};
    var bindings = 0;

    // -- Helpers

    function shouldAutosave($field) {
        var tag  = ($field.prop('tagName') || '').toLowerCase();
        var type = ($field.attr('type')    || '').toLowerCase();

        if (tag === 'textarea' || tag === 'select') return true;
        if (type === 'checkbox')                    return true;
        if (tag === 'input')                        return AUTOSAVE_INPUT_TYPES.includes(type);

        return false;
    }

    function getFieldValue($field) {
        if (!$field || !$field.jquery) return '';
        if ($field.is(':checkbox')) return $field.is(':checked') ? 1 : 0;
        return ($field.val() || '').trim();
    }

    /**
     * Whether a field still holds its baseline. Currency and
     * percent fields are reformatted by input-format.js on focus
     * ('$150.00' to '150') and again on blur, so their strings
     * differ while the amount does not; those compare as parsed
     * amounts. parseMoney keeps empty (null) apart from 0, so
     * typing 0 into an empty field still saves.
     */
    function sameValue($field, value, original) {
        if (value === original) return true;
        if (original === undefined || !window.TSSGFormat) return false;

        var format = String($field.attr('data-format') || '');
        if (format !== 'currency' && format !== 'percent') return false;

        return window.TSSGFormat.parseMoney(value)
            === window.TSSGFormat.parseMoney(original);
    }

    // -- UI feedback

    /**
     * Flash a green dot next to the field's label.
     * Renders an empty <span class="save-dot">; CSS owns the
     * shape, the pulse, and the fade. No inline styles.
     */
    function showSavedFlash($field) {
        var fieldId = $field.attr('id');
        if (!fieldId) return;
        var $label  = $('label[for="' + fieldId + '"]');
        if (!$label.length) return;

        var $dot = $label.find('.save-dot');
        if (!$dot.length) {
            $dot = $('<span class="save-dot" aria-hidden="true"></span>');
            $label.append($dot);
        }

        $dot.removeClass('is-fading').addClass('is-visible');

        setTimeout(function () {
            $dot.removeClass('is-visible').addClass('is-fading');
            setTimeout(function () { $dot.remove(); }, 300);
        }, FLASH_MS);
    }

    function showError($field, res) {
        var Validation = window.TSSGValidation;

        if (Validation) {
            Validation.showFieldError($field, res);
            return;
        }

        var $wrap    = $field.closest('.field');
        var level    = res.level || 'error';
        var msgClass = 'field-message field-message--' + level;

        $field.removeClass('input-error input-warning input-info').addClass('input-' + level);
        $wrap.removeClass('has-error has-warning has-info').addClass('has-' + level);

        var $existing = $wrap.find('.field-message');
        if ($existing.length) {
            $existing.attr('class', msgClass).text(res.message);
        } else {
            $('<span>').attr({ class: msgClass, role: 'alert' })
                       .text(res.message)
                       .appendTo($wrap);
        }
    }

    function clearError($field) {
        var Validation = window.TSSGValidation;

        if (Validation) {
            Validation.clearFieldError($field);
            return;
        }

        var $wrap = $field.closest('.field');
        $field.removeClass('input-error input-warning input-info');
        $wrap.removeClass('has-error has-warning has-info');
        $wrap.find('.field-message').remove();
    }

    // -- Idle tracking
    //
    // Leaving the page (Done, the back link) must not cut a save off.
    // A request is counted from the moment it starts until it
    // settles. A typed value is not a request yet: it waits out its
    // debounce first, so each binding registers how to send it at
    // once, and whenIdle() does that before it starts waiting.

    function resolveWaiters() {
        if (inFlight > 0 || holds > 0) return;

        var ready = waiters;
        waiters = [];

        ready.forEach(function (idle) { idle.resolve(); });
    }

    /**
     * Count a request until it settles. Takes TSSGAjax's thenable or
     * a jQuery promise (anything with always()), or a native promise;
     * anything else passes through uncounted.
     */
    function track(promise) {
        if (!promise) return promise;

        var settled = false;
        var settle  = function () {
            if (settled) return;
            settled = true;
            inFlight--;
            resolveWaiters();
        };

        if (typeof promise.always === 'function') {
            inFlight++;
            promise.always(settle);
        } else if (typeof promise.then === 'function') {
            inFlight++;
            promise.then(settle, settle);
        }

        return promise;
    }

    /**
     * Send every pending debounce now, then resolve when nothing is
     * in flight and nothing is held. A flushed save starts its request
     * synchronously, so it is counted before the first check, and the
     * check runs again on every settle, so a request that starts as
     * another ends (a serial binding's next save) is waited for too.
     */
    function whenIdle() {
        var pending = flushes;
        flushes = {};

        Object.keys(pending).forEach(function (key) { pending[key](); });

        var idle = $.Deferred();
        waiters.push(idle);
        resolveWaiters();

        return idle.promise();
    }

    /**
     * Keep whenIdle() waiting until the returned function is called.
     * Calling it again does nothing, so every exit of a confirm can
     * release without counting which one ran first.
     */
    function hold() {
        var released = false;
        holds++;

        return function release() {
            if (released) return;
            released = true;
            holds--;
            resolveWaiters();
        };
    }

    // -- AJAX

    /**
     * Fire the AJAX save and handle the response.
     *
     * On success, triggers tssg:field-saved with:
     *   { field, value, addressId, $field, responseData }
     *
     * Routes through TSSGAjax so the nonce map is the single
     * source of truth. silentFail=true because save-core owns
     * its own UI feedback (field-message + flash). Returns the
     * request's promise, tracked so whenIdle() waits for it, or
     * nothing when the page is locked.
     */
    function performSave(ajaxAction, payload, $field) {
        // Read-only guard: skip when page is locked.
        if ($('#poststuff').hasClass('is-deleted')
            || $('#poststuff').hasClass('is-locked')) {
            return;
        }

        return track(window.TSSGAjax.post(ajaxAction, payload, { silentFail: true })
            .done(function (data, response) {
                showSavedFlash($field);

                $(document).trigger('tssg:field-saved', [{
                    field:        payload.field || payload.key || null,
                    value:        payload.value,
                    addressId:    $field.data('address-id') || null,
                    $field:       $field,
                    responseData: data || null,
                }]);

                if (data && data.warning) {
                    showError($field, data.warning);
                }

                // response is the raw wp_send_json envelope -- not
                // currently used here but exposed for consistency.
                void response;
            })
            .fail(function (res, textStatus) {
                if (res === null) {
                    // Network or timeout.
                    showError($field, {
                        message: textStatus === 'timeout'
                            ? 'Request timed out -- please try again.'
                            : 'Network error -- please check your connection.',
                        level:   'error',
                    });
                    return;
                }

                showError($field, {
                    message: (res.data && res.data.message) || 'Error saving field.',
                    level:   (res.data && res.data.level)   || 'error',
                });
            }));
    }

    // -- Event binding

    /**
     * Wire all autosave listeners for a selector and payload
     * builder. Delegated on document so dynamically added
     * fields work without rebinding.
     */
    function bindSaveListeners(config) {
        var selector     = config.selector;
        var ajaxAction   = config.ajaxAction;
        var buildPayload = config.buildPayload;
        var getFieldKey  = config.getFieldKey;
        var Validation   = window.TSSGValidation;

        var bindingId     = ++bindings;
        var debounceTimer = null;
        var queue         = $.when();

        // Every save below goes through here. A serial binding
        // chains each request on the one before, failed or not.
        //
        // Each link resolves on its request's always(): performSave
        // returns TSSGAjax's thenable, which has no then(), and a
        // then() chain adopts only a value that does, so returning
        // the thenable itself would let the next request start at
        // once. The chain is tracked from the moment a save joins
        // it, so whenIdle() also waits for saves still queued.
        function save($field) {
            var payload = buildPayload($field);

            if (!config.serial) {
                performSave(ajaxAction, payload, $field);
                return;
            }

            var run = function () {
                var sent    = $.Deferred();
                var request = performSave(ajaxAction, payload, $field);

                if (request) {
                    request.always(function () { sent.resolve(); });
                } else {
                    sent.resolve();
                }

                return sent.promise();
            };

            queue = queue.then(run, run);
            track(queue);
        }

        // The input debounce. While it is pending, whenIdle() can
        // send it at once through this binding's entry in flushes;
        // the entry goes when the timer fires or a blur, change or
        // force-save takes over.
        function debounce(send) {
            cancelDebounce();

            debounceTimer = setTimeout(function () {
                cancelDebounce();
                send();
            }, DEBOUNCE_MS);

            flushes[bindingId] = function () {
                cancelDebounce();
                send();
            };
        }

        function cancelDebounce() {
            clearTimeout(debounceTimer);
            debounceTimer = null;
            delete flushes[bindingId];
        }

        // Focus: capture baseline value.
        $(document).on('focus', selector, function () {
            var $field = $(this);
            if (!shouldAutosave($field)) return;
            $field.data('original-value', getFieldValue($field));
        });

        // Input: debounced background save, no error display
        // (blur handles that).
        $(document).on('input', selector, function () {
            var $field = $(this);
            if (!shouldAutosave($field)) return;

            var value    = getFieldValue($field);
            var original = $field.data('original-value');
            if (sameValue($field, value, original)) return;

            debounce(function () {
                if (Validation) {
                    var res = Validation.validateField(getFieldKey($field), value);
                    if (res !== null && !res.valid && res.level === 'error') return;
                }

                // Field may have been detached mid-debounce. Any
                // autosave field carries one of these two keys;
                // testing only data-field meant a settings field
                // never passed and settings saved on blur alone.
                if (!$field.attr('data-field')
                    && !$field.attr('data-autosave-key')) return;

                // The posted value is the new baseline. Without this,
                // typing back to the focus value afterwards matches
                // the stale baseline and the blur never saves it.
                $field.data('original-value', value);
                save($field);
            });
        });

        // Blur: immediate save with full validation feedback.
        // Checkboxes and dates are handled by change instead, and
        // so are selects (their change is reliable; their blur is
        // not, after a native mobile picker).
        $(document).on('blur', selector, function () {
            var $field = $(this);
            if (!shouldAutosave($field)) return;

            var tag  = ($field.prop('tagName') || '').toLowerCase();
            var type = ($field.attr('type')    || '').toLowerCase();
            if (type === 'checkbox' || type === 'date' || tag === 'select') return;

            var value    = getFieldValue($field);
            var original = $field.data('original-value');
            if (sameValue($field, value, original)) return;

            cancelDebounce();

            if (Validation) {
                var key = getFieldKey($field);
                var res = Validation.validateField(key, value);

                if (res !== null && !res.valid) {
                    if (res.level === 'error') {
                        Validation.showFieldError($field, res);
                        return;
                    }
                    if (res.level === 'warning') {
                        Validation.showFieldWarning($field, res.message);
                    }
                } else {
                    Validation.clearFieldError($field);
                }
            }

            save($field);
        });

        // Change: immediate save for selects, dates, checkboxes,
        // and hidden inputs (segmented toggles, date presets).
        $(document).on('change', selector, function () {
            var $field = $(this);
            var tag    = ($field.prop('tagName') || '').toLowerCase();
            var type   = ($field.attr('type')    || '').toLowerCase();

            // Selects fire on change. A native select and a
            // searchable-select both trigger change, while blur is
            // unreliable after a mobile picker, so selects save
            // here rather than on blur. Selects get focus, so the
            // baseline is already primed; re-prime after saving so a
            // trailing blur can not double-save. The creatable
            // placeholder is skipped -- creatable-select.js owns the
            // handoff to the new-value input.
            if (tag === 'select') {
                var selectValue = getFieldValue($field);
                if (String(selectValue) === '__new__') return;

                var selectOriginal = $field.data('original-value');
                if (selectValue === selectOriginal) return;

                $field.data('original-value', selectValue);
                cancelDebounce();
                save($field);
                return;
            }

            // Checkboxes always fire on change.
            if (type === 'checkbox') {
                cancelDebounce();
                save($field);
                return;
            }

            // Date inputs fire on change (picker triggers change,
            // not input).
            if (type === 'date') {
                var value    = getFieldValue($field);
                var original = $field.data('original-value');
                if (value === original) return;

                cancelDebounce();
                save($field);
                return;
            }

            // Hidden inputs (segmented toggles, due-date preset)
            // never receive focus, so original-value is primed
            // here instead of in the focus handler.
            if (type === 'hidden') {
                var hiddenValue    = getFieldValue($field);
                var hiddenOriginal = $field.data('original-value');
                if (hiddenValue === hiddenOriginal) return;

                $field.data('original-value', hiddenValue);
                cancelDebounce();
                save($field);
            }
        });

        // External force-save trigger.
        $(document).on('tssg:force-save', function (e, $field) {
            if (!$field || !$field.jquery || !$field.is(selector)) return;
            if (!shouldAutosave($field)) return;

            cancelDebounce();

            if (Validation) {
                var res = Validation.validateField(getFieldKey($field), getFieldValue($field));
                if (res !== null && !res.valid && res.level === 'error') {
                    Validation.showFieldError($field, res);
                    return;
                }
            }

            save($field);
            showSavedFlash($field);
        });
    }

    // -- Public API

    window.TSSGSave = {
        bindSaveListeners: bindSaveListeners,
        performSave:       performSave,
        showSavedFlash:    showSavedFlash,
        showError:         showError,
        clearError:        clearError,
        getFieldValue:     getFieldValue,
        shouldAutosave:    shouldAutosave,
        whenIdle:          whenIdle,
        track:             track,
        hold:              hold,
    };

}(window, jQuery));
