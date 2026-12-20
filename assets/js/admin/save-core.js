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
 *                                          is open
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
 *   onLeave(request)                       Register the page's parting
 *                                          request: a function given
 *                                          { idle } and answering
 *                                          { action, payload }, or null
 *                                          while there is nothing to send
 *   beforeLeave()                          whenIdle(), then the parting
 *                                          request; resolves when both are
 *                                          in. Done, the back link and a
 *                                          clicked link wait on it before
 *                                          they navigate
 *
 * Leaving the page (see "Leaving the page" below): a plain click on a
 * link waits for the page's saves before it loads the next one, and
 * whatever has not been sent when the page goes anyway (the back
 * button, a reload, a closed tab) is sent as a beacon. A page may
 * register one parting request (onLeave), sent after its saves by
 * either way out. A typed value sent as a beacon is also kept in the
 * tab for a moment, and the page that loads next puts it back where
 * it was drawn without it (see "Back after a reload" below).
 *
 * tssg:field-saved event shape:
 *   $(document).trigger('tssg:field-saved', [{
 *     field, value, addressId, $field, responseData
 *   }])
 *
 * tssg:field-restored is raised on a field a reload put a parted
 * value back into, once its save is on its way: a script that draws
 * the field another way draws it again (email-editor.js).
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
 *                value. A name in place of true shares the turn with
 *                every binding that gives the same name: 'record' is
 *                the page's record, its own fields and its lines,
 *                whose totals each save works out from the whole.
 *                Each payload is still built when its field changes.
 *
 * Requires:
 *   tssg-ajax-core     (window.TSSGAjax)
 *   tssg-validation    (window.TSSGValidation)
 *   tssg-input-format  (window.TSSGFormat, for money comparisons)
 *   tssg-dom-core      (window.TSSGDom, for a date whose year is
 *                       still being typed)
 */

(function (window, $) {
    'use strict';

    var AUTOSAVE_INPUT_TYPES = [
        'text', 'email', 'url', 'tel', 'number',
        'search', 'password', 'date', 'hidden',
    ];
    var DEBOUNCE_MS = 3000;
    var FLASH_MS    = 380;
    // The longest a link waits for the page's saves before it leaves.
    var LEAVE_MS    = 4000;

    // A value a page sent as it went, kept in the tab for the page
    // that loads next (Back after a reload): where it is kept, how
    // long one is worth putting back, and the fields it is kept for.
    var PARTED_KEY        = 'tssg-parted';
    var PARTED_MS         = 30000;
    var TYPED_INPUT_TYPES = ['text', 'email', 'url', 'tel', 'number', 'search'];

    // Idle state, shared by every binding on the page: requests in
    // flight, open holds, whenIdle() promises still waiting, and each
    // binding's pending debounce, keyed by binding.
    var inFlight = 0;
    var holds    = 0;
    var waiters  = [];
    var flushes  = {};
    var bindings = 0;

    // Leaving state: true from pagehide until the page is shown again,
    // and each serial binding's way to send what still waits its turn.
    var leaving = false;
    var unsent  = {};

    // The page's parting request (onLeave), and whether this leave has
    // sent it.
    var parting     = null;
    var partingSent = false;

    // The turn a named serial binding shares with the others of its
    // name: the tail of the chain, by name.
    var turns = {};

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

        var $wrap    = $field.closest('.field, .setting-field');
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

        var $wrap = $field.closest('.field, .setting-field');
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

        // A write after the parting request leaves more to send.
        partingSent = false;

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

    /** Send every typed value still waiting out its debounce. */
    function flushPending() {
        var pending = flushes;
        flushes = {};

        Object.keys(pending).forEach(function (key) { pending[key](); });
    }

    /**
     * Send every pending debounce now, then resolve when nothing is
     * in flight and nothing is held. A flushed save starts its request
     * synchronously, so it is counted before the first check, and the
     * check runs again on every settle, so a request that starts as
     * another ends (a serial binding's next save) is waited for too.
     */
    function whenIdle() {
        flushPending();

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
        // Read-only guard: skip when page is locked. A field in a
        // region the lock leaves open (.tssg-lock-open, edit.css)
        // still saves; a trashed record has no such region.
        if ($('#poststuff').hasClass('is-deleted')
            || ($('#poststuff').hasClass('is-locked')
                && !$field.closest('.tssg-lock-open').length)) {
            return;
        }

        // The page is going. A request started now would be dropped
        // with it, so the save goes as a beacon and has no answer;
        // like any write, it makes the parting request due again. The
        // value is kept for the page that loads next, which may be
        // drawn before the beacon lands (Back after a reload).
        if (leaving) {
            partingSent = false;
            window.TSSGAjax.beacon(ajaxAction, payload);
            keepParted(ajaxAction, payload, $field);
            return;
        }

        return track(window.TSSGAjax.post(ajaxAction, payload, { silentFail: true })
            .done(function (data, response) {
                showSavedFlash($field);

                // What the record holds now, as the server spelled it
                // where it changed it, which a value parted later is
                // put back over (keepParted())
                $field.data('saved-value', data && typeof data.stored === 'string'
                    ? data.stored.trim()
                    : String(payload.value == null ? '' : payload.value));

                // An error a refused save left under the field ends
                // with the save that goes through. A date field has
                // no blur validation to clear it, and typing a date
                // over another empties the field on the way, which
                // the server refuses: the date then saved under an
                // error that was no longer true.
                if ($field.data('save-refused')) {
                    // The word about a year left half typed is the
                    // field's own, and stays until the year is whole.
                    if (!$field.data('year-unfinished')) clearError($field);
                    $field.removeData('save-refused');
                }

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
                $field.data('save-refused', true);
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
        var shared        = typeof config.serial === 'string' ? config.serial : '';
        var queue         = $.when();
        var waiting       = [];
        var typed         = null;

        // Every save below goes through here. A serial binding
        // chains each request on the one before, failed or not.
        //
        // Each link resolves on its request's always(): performSave
        // returns TSSGAjax's thenable, which has no then(), and a
        // then() chain adopts only a value that does, so returning
        // the thenable itself would let the next request start at
        // once. The chain is tracked from the moment a save joins
        // it, so whenIdle() also waits for saves still queued.
        //
        // A serial save that has not had its turn waits in `waiting`,
        // so a page that goes before the turn comes can still send it
        // (unsent, read by the pagehide handler).
        function save($field) {
            var payload = buildPayload($field);

            forget($field);

            if (!config.serial || leaving) {
                performSave(ajaxAction, payload, $field);
                return;
            }

            var job = { payload: payload, $field: $field };
            waiting.push(job);

            var run = function () {
                var sent = $.Deferred();
                var at   = waiting.indexOf(job);

                // Gone already: the page left and came back from the
                // back-forward cache, and the job went as a beacon.
                if (at === -1) {
                    return sent.resolve().promise();
                }
                waiting.splice(at, 1);

                var request = performSave(ajaxAction, payload, $field);

                if (request) {
                    request.always(function () { sent.resolve(); });
                } else {
                    sent.resolve();
                }

                return sent.promise();
            };

            // A named turn is one chain for every binding of the name.
            var tail = shared ? (turns[shared] || $.when()) : queue;

            tail = tail.then(run, run);
            track(tail);

            if (shared) {
                turns[shared] = tail;
            } else {
                queue = tail;
            }
        }

        // Beacons go out together and may land in any order, so of
        // several saves of one field only the last is sent, and none
        // for the field sendTyped() is about to send again.
        unsent[bindingId] = function () {
            var jobs = waiting.splice(0);

            jobs.forEach(function (job, at) {
                var field = job.$field[0];
                var later = jobs.slice(at + 1).some(function (next) { return next.$field[0] === field; });

                if (later || (typed && typed[0] === field)) return;

                performSave(ajaxAction, job.payload, job.$field);
            });
        };

        // The input debounce: the timer alone. What a page that is
        // leaving must still send is kept apart, in `typed`.
        function debounce(send) {
            cancelDebounce();

            debounceTimer = setTimeout(function () {
                debounceTimer = null;
                send();
            }, DEBOUNCE_MS);
        }

        function cancelDebounce() {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }

        // The field that holds a typed value not sent yet. While
        // there is one, this binding's entry in flushes sends it:
        // whenIdle() before a page goes on, and the page itself when
        // it is hidden or leaves. It is kept whether or not the
        // debounce saves this kind of field, so a line, an address or
        // a contact, which save when the field is left, are sent too
        // when the page leaves with one still focused.
        function remember($field) {
            typed = $field;
            flushes[bindingId] = sendTyped;
        }

        function forget($field) {
            if (!typed || ($field && typed[0] !== $field[0])) return;

            typed = null;
            delete flushes[bindingId];
        }

        // What a blur would send, without the messages a blur shows:
        // the page is going, so nobody is there to read them.
        function sendTyped() {
            var $field = typed;

            cancelDebounce();
            forget();

            if (!$field || !$.contains(document.documentElement, $field[0])) return;

            var value = getFieldValue($field);
            if (sameValue($field, value, $field.data('original-value'))) return;

            if (Validation) {
                var res = Validation.validateField(getFieldKey($field), value);
                if (res !== null && !res.valid && res.level === 'error') return;
            }

            $field.data('original-value', value);
            save($field);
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

            // Typed back to what it was: nothing waits to be sent.
            if (sameValue($field, value, original)) {
                cancelDebounce();
                forget($field);
                return;
            }

            remember($field);

            debounce(function () {
                if (Validation) {
                    var res = Validation.validateField(getFieldKey($field), value);
                    if (res !== null && !res.valid && res.level === 'error') return;
                }

                // A value still being typed saves by itself only on
                // a record's own field or a setting, the two keys
                // below. Every other binding (a line, an address, a
                // contact, a profile field) saves when its field is
                // left; sendTyped() is that for a page that leaves.
                if (!$field.attr('data-field')
                    && !$field.attr('data-autosave-key')) return;

                // A secret's field (x-tssg.secret-input) saves when it
                // is left as well, setting or not: a half-typed key
                // would replace a working one, and its Cancel could
                // not take it back.
                if ($field.is('[data-save-when-left]')) return;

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

            // A date left with its year half typed was never saved
            // (the change handler below), and the field says why.
            if (type === 'date' && Validation && window.TSSGDom.unfinishedYear(getFieldValue($field))) {
                Validation.showFieldError($field, { valid: false, level: 'error', message: 'Enter the year in four digits.' });
                $field.data('year-unfinished', true);
            }

            if (type === 'checkbox' || type === 'date' || tag === 'select') return;

            // The field is left: it saves below or has nothing to.
            forget($field);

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

                // A date typed at a keyboard changes with every
                // digit, and its year reads 0002, 0020 and 0202 on
                // the way to 2026. Each was saved, and logged, as a
                // date of the first millennium. A year of fewer than
                // four digits is one still being typed: the change
                // that completes it saves.
                if (window.TSSGDom.unfinishedYear(value)) return;

                // The year is whole again, whether or not the date
                // is a new one: the word a blur left about it goes.
                if (Validation && $field.data('year-unfinished')) {
                    Validation.clearFieldError($field);
                    $field.removeData('year-unfinished');
                }
                if (value === original) return;

                // The posted date is the new baseline, as a select's
                // value is. The focus stays in a date field through
                // every pick and every typed segment, so without
                // this a date changed and then put back to what the
                // field held on focus matched the stale baseline and
                // was never sent: the screen read one date and the
                // record kept the other.
                $field.data('original-value', value);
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

        // What a page of this tab sent as it went, put back where this
        // page was drawn without it, once every script has started
        // (an editor that draws the field another way among them).
        $(function () {
            setTimeout(function () { restoreParted(ajaxAction, selector, buildPayload, save); }, 0);
        });
    }

    // -- Leaving the page
    //
    // Done and the back link wait for the page's saves themselves
    // (header.js). Every other way out is handled here, in three
    // parts.
    //
    // A plain click on a link that would load another page in this
    // tab waits for the saves first, LEAVE_MS at most: the blur that
    // click caused has just started one, and the browser drops a
    // request that is still out when the page unloads. The listener
    // sits on window, after every handler on the document, so a link
    // another script has taken (a tab, a modal, Done) is left to it.
    //
    // A page that goes with no link (the back button, a reload, a
    // closed tab) cannot be made to wait. What it has not sent yet,
    // a typed value in its debounce or a serial save waiting its
    // turn, is sent as a beacon, which the browser delivers after
    // the page is gone. A request already out is the browser's.
    //
    // A hidden page (another tab, another app on a phone) sends its
    // typed values at once: a phone may never show the page again.
    //
    // A page may have one request of its own to send on the way out,
    // after its saves (a Books editor posts what was saved). It
    // registers a function with onLeave() that answers { action,
    // payload }, or null while there is nothing to send. A link, Done
    // and the back link wait for the answer; a page that goes with no
    // link sends it as a beacon behind its saves. The function is
    // told whether the saves are in ({ idle: true }) or were still on
    // their way as the page went ({ idle: false }), when the server
    // may read the parting request before them. A hidden page keeps
    // it: the person may come back and carry on.

    function busy() {
        return inFlight > 0 || Object.keys(flushes).length > 0;
    }

    function onLeave(request) {
        parting = request;
    }

    /** The parting request this leave has still to send, or null. */
    function partingRequest(idle) {
        if (!parting || partingSent || !window.TSSGAjax) return null;

        var request = parting({ idle: idle });

        return request && request.action ? request : null;
    }

    /**
     * The page's saves, then its parting request: resolved when both
     * are in, whatever either answered. What Done, the back link and a
     * clicked link wait for.
     */
    function beforeLeave() {
        var done = $.Deferred();

        whenIdle().always(function () {
            var request = partingRequest(true);

            if (!request) {
                done.resolve();
                return;
            }

            // Counted like a save, so a second press of Done, or a
            // link clicked while this one is out, waits for its answer
            // too and does not leave ahead of it.
            var sent = track(window.TSSGAjax.post(request.action, request.payload || {}, { silentFail: true }));

            partingSent = true;
            sent.always(function () { done.resolve(); });
        });

        return done.promise();
    }

    function leavesThisTab(link) {
        var href = link.getAttribute('href') || '';

        if (href === '' || href.charAt(0) === '#') return false;
        if (/^(javascript|mailto|tel):/i.test(href)) return false;
        if (link.hasAttribute('download')) return false;

        return !link.target || link.target === '_self';
    }

    // The wait a clicked link is in, or null. One runs at a time and
    // follows the last link clicked. A page that goes another way
    // first (the back button) ends it, so the page cannot jump to the
    // link when the browser shows it again.
    var leave = null;

    window.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link || !leavesThisTab(link)) return;

        if (leave) {
            e.preventDefault();
            leave.href = link.href;
            return;
        }
        if (!busy() && !partingRequest(true)) return;

        e.preventDefault();

        var mine = leave = { href: link.href };
        var go   = function () {
            if (leave !== mine) return;
            leave = null;
            window.location.href = mine.href;
        };

        beforeLeave().always(go);
        setTimeout(go, LEAVE_MS);
    });

    // Oldest first: the saves waiting their turn, then the values
    // typed since, then the parting request, unless a link's wait
    // already sent it.
    window.addEventListener('pagehide', function () {
        var idle = !busy();

        leaving = true;
        leave   = null;

        Object.keys(unsent).forEach(function (key) { unsent[key](); });
        flushPending();

        var request = partingRequest(idle);
        if (request) {
            partingSent = true;
            window.TSSGAjax.beacon(request.action, request.payload || {});
        }
    });

    // Back from the back-forward cache: the page saves as it did, and
    // what it parted with is in its own fields again, so nothing kept
    // for it is put back over a later save (Back after a reload).
    window.addEventListener('pageshow', function (e) {
        leaving     = false;
        partingSent = false;

        if (e.persisted) dropParted(null);
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden' && !leaving) flushPending();
    });

    // -- Back after a reload
    //
    // A beacon is delivered after the page has gone, and a reload's
    // own request can be read first: the page comes back drawn from
    // the record as it stood before the save, though the save lands
    // a moment later, and the next edit made there saves the old
    // value back over it. A body edited in the email editor's Write
    // and reloaded inside the debounce came back without the edit,
    // and an edit in HTML then saved the old body for good (Grok's
    // receipt of 3.1.1-rc.1).
    //
    // So a typed value sent as a beacon is also kept in the tab's
    // sessionStorage, PARTED_MS at most, with the page and the field
    // it belongs to and what the record held before it. The page
    // that loads next puts it back only where that page was drawn
    // with what the record held before, which is a page drawn ahead
    // of its beacon: a page that shows the value already, or shows
    // something else (a later save, another sign-in's), lets it go.
    // A password and a secret are never kept, and a choice saves on
    // its change, so only typed text is.

    function restorable($field) {
        if (!$field || !$field.jquery || $field.is('[data-save-when-left]')) return false;

        var tag  = ($field.prop('tagName') || '').toLowerCase();
        var type = ($field.attr('type')    || 'text').toLowerCase();

        return tag === 'textarea' || (tag === 'input' && TYPED_INPUT_TYPES.includes(type));
    }

    function pageName() {
        return window.location.pathname + window.location.search;
    }

    // The field a payload saves into: its action and every key but
    // the value, in one order.
    function fieldName(action, payload) {
        var keys = Object.keys(payload || {}).filter(function (key) { return key !== 'value'; }).sort();

        return action + '?' + keys.map(function (key) {
            return key + '=' + String(payload[key] == null ? '' : payload[key]);
        }).join('&');
    }

    /** What the tab keeps, without anything kept too long ago. */
    function parted() {
        var list;

        try {
            list = JSON.parse(window.sessionStorage.getItem(PARTED_KEY) || '[]');
        } catch (e) {
            return [];
        }

        var now = Date.now();

        return Array.isArray(list)
            ? list.filter(function (entry) { return entry && now - entry.at < PARTED_MS; })
            : [];
    }

    function writeParted(list) {
        try {
            if (list.length) {
                window.sessionStorage.setItem(PARTED_KEY, JSON.stringify(list));
            } else {
                window.sessionStorage.removeItem(PARTED_KEY);
            }
        } catch (e) {
            // A tab that keeps nothing (storage off or full) leaves
            // the beacon to land on its own
        }
    }

    function keepParted(action, payload, $field) {
        if (!restorable($field)) return;

        var page = pageName();
        var name = fieldName(action, payload);
        var held = $field.data('saved-value');
        var from = held === undefined ? String($field.prop('defaultValue') || '').trim() : String(held);
        var list = parted().filter(function (entry) { return entry.page !== page || entry.name !== name; });

        list.push({
            page:  page,
            name:  name,
            from:  from,
            value: String(payload.value == null ? '' : payload.value),
            at:    Date.now(),
        });

        writeParted(list);
    }

    /** Let one kept value go, or with null every one of this page. */
    function dropParted(gone) {
        var page = pageName();

        writeParted(parted().filter(function (entry) {
            return entry.page !== page || (gone !== null && entry.name !== gone.name);
        }));
    }

    function restoreParted(action, selector, buildPayload, save) {
        var page    = pageName();
        var waiting = parted().filter(function (entry) {
            return entry.page === page && entry.name.indexOf(action + '?') === 0;
        });

        if (!waiting.length) return;

        $(selector).each(function () {
            var $field = $(this);

            if (!restorable($field)) return;

            var name  = fieldName(action, buildPayload($field));
            var entry = waiting.filter(function (one) { return one.name === name; })[0];

            if (!entry) return;

            dropParted(entry);

            if (getFieldValue($field) !== entry.from || entry.from === entry.value) return;

            // The save is on its way before anyone is told, so a
            // script that waits for the page's saves waits for this one
            $field.val(entry.value);
            $field.data('original-value', getFieldValue($field));
            save($field);
            $field.trigger('tssg:field-restored');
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
        onLeave:           onLeave,
        beforeLeave:       beforeLeave,
    };

}(window, jQuery));
