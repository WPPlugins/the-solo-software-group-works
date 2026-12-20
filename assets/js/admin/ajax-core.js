// assets/js/admin/ajax-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGAjax - shared WP-AJAX transport.
 *
 * Resolves nonces by AJAX action name from window.tssgNonces.
 * Returns a chainable { done, fail, always } thenable. Auto-shows
 * a TSSGModal alert on backend errors and network failures unless
 * opts.silentFail is set. Distinguishes timeouts from generic
 * network errors.
 *
 * Public API (window.TSSGAjax):
 *   post(action, payload, opts)        POST returning a thenable
 *   beacon(action, payload)            the same write as a beacon, for a
 *                                      page that is going; no answer
 *   confirmThen(modalOpts, fn, onCancel)  TSSGModal.confirm + callback
 *   confirmPost(modalOpts, action, payload, opts)  shorthand
 *   withBusy($btn, busyText, fn)       run fn while button is busy
 *   busyLabel($el, text)               a busy label at the control's own size
 *   networkErrorAlert(textStatus)      standard network/timeout alert
 *   ajaxUrl()                          resolved admin-ajax URL
 *   nonce(action)                      nonce from tssgNonces map
 *   message(res, fallback)             pull res.data.message or default
 *   asksAgain(res)                     true when the answer asks for the
 *                                      password again (Utils\Reauth)
 *   underGuard(fn)                     run fn as TSSGReauth.guard()'s request
 *   hexOf(text)                        the bytes of what was typed, as hex,
 *                                      the way a secret travels
 *
 * post() opts:
 *   silentFail     bool   skip the auto-alert on failure
 *   errorTitle     string title for backend-error alert
 *   errorFallback  string fallback message when the response has none
 *
 * A successful answer that carries held_emails is said as a toast
 * once the caller's handlers have run and no dialog is up
 * (sayHeldEmails).
 *
 * A refusal that asks for the password again (its data carries
 * reauth) raises no alert when the request was made under
 * TSSGReauth.guard(), which answers it with the prompt and sends
 * the request again. Made without the guard, it is a refusal like
 * any other.
 *
 * Requires: jQuery, TSSGModal (optional - falls back to window.alert),
 * TSSGToast (optional - a held email is then said by nothing here)
 */

(function (window, $) {
    'use strict';

    var NET_ERR_TITLE   = 'Network Error';
    var NET_ERR_MSG     = 'Could not reach the server. Please try again.';
    var TIMEOUT_TITLE   = 'Request Timed Out';
    var TIMEOUT_MSG     = 'The request took too long. Check your connection and try again.';
    var GENERIC_ERR_MSG = 'The server returned an error. Please try again.';

    // How long the toast for a held email stays, two sentences that
    // have to be read where a plain toast is a word or two, and how
    // often it looks again while a dialog is up.
    var HELD_TOAST_MS   = 12000;
    var HELD_WAIT_MS    = 400;

    function ajaxUrl() {
        return (window.tssgHeaderData && window.tssgHeaderData.ajaxurl)
            || window.ajaxurl
            || '';
    }

    function nonce(action) {
        return (window.tssgNonces || {})[action] || '';
    }

    /**
     * Pull a human-readable error message out of a wp_send_json_error
     * response. Handles both object payloads ({message: '...'}) and
     * string payloads (wp_send_json_error('plain text')).
     */
    function message(res, fallback) {
        if (res && res.data && typeof res.data === 'object' && res.data.message) {
            return res.data.message;
        }
        if (res && res.data && typeof res.data === 'string') {
            return res.data;
        }
        return fallback || GENERIC_ERR_MSG;
    }

    /**
     * True when a refusal is Utils\Reauth's: the request stands, and
     * is to be sent again once the person has typed their password.
     */
    function asksAgain(res) {
        return !!(res && res.success === false && res.data && res.data.reauth === true);
    }

    // How many guards are making their request this very moment. A
    // post() made under one leaves Reauth's refusal to the guard.
    var guards = 0;

    /**
     * Run fn, which makes TSSGReauth.guard()'s request, and answer
     * what it returns.
     */
    function underGuard(fn) {
        guards++;

        try {
            return fn();
        } finally {
            guards--;
        }
    }

    /**
     * The bytes of what was typed, as hex. Every read of a request
     * is a sanitized one, and a secret has to arrive exactly as it
     * was typed (Utils\TypedSecret turns it back).
     */
    function hexOf(text) {
        var bytes = [];
        var hex   = '';
        var i;

        if (window.TextEncoder) {
            bytes = new window.TextEncoder().encode(String(text));
        } else {
            // The same bytes, where the browser has no encoder.
            var escaped = window.unescape(window.encodeURIComponent(String(text)));
            for (i = 0; i < escaped.length; i++) bytes.push(escaped.charCodeAt(i));
        }

        for (i = 0; i < bytes.length; i++) {
            hex += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16);
        }

        return hex;
    }

    /**
     * Show a network-error alert via TSSGModal, or fall back to
     * window.alert if the modal layer is missing. Timeout shows a
     * distinct title and message.
     */
    function networkErrorAlert(textStatus) {
        var isTimeout = textStatus === 'timeout';
        var title = isTimeout ? TIMEOUT_TITLE : NET_ERR_TITLE;
        var msg   = isTimeout ? TIMEOUT_MSG   : NET_ERR_MSG;

        if (window.TSSGModal && window.TSSGModal.alert) {
            window.TSSGModal.alert({ title: title, message: msg });
            return;
        }
        window.alert(msg);
    }

    function backendErrorAlert(res, fallback, title) {
        var msg = message(res, fallback);
        if (window.TSSGModal && window.TSSGModal.alert) {
            window.TSSGModal.alert({ title: title || 'Error', message: msg });
            return;
        }
        window.alert(msg);
    }

    // Every call carries its handler's nonce and the public-AJAX
    // nonce: a handler that also serves client pages verifies the
    // latter beside the record token, whoever the caller is.
    function bodyFor(action, payload) {
        return $.extend({
            action:      action,
            nonce:       nonce(action),
            _tssg_nonce: nonce('tssg_public_ajax'),
        }, payload || {});
    }

    /**
     * Send a write the page cannot wait for. A request started while
     * a page unloads is dropped with it; a beacon is delivered after
     * the page has gone. Carries what post() carries, flat values
     * only, and nothing comes back. False when the browser has no
     * beacon or refused this one.
     */
    function beacon(action, payload) {
        if (!window.navigator || !window.navigator.sendBeacon) return false;

        var body = bodyFor(action, payload);
        var form = new window.FormData();

        Object.keys(body).forEach(function (key) {
            var value = body[key];
            form.append(key, value === null || value === undefined ? '' : String(value));
        });

        return window.navigator.sendBeacon(ajaxUrl(), form);
    }

    /**
     * An email the request's work would have sent to a bounced
     * address was held back (held_emails, HandlesAjaxDispatch). The
     * sentence says which address and how the mark is cleared, and
     * it is said after the caller's own handlers so that it stands
     * over whatever toast they raised: "Saved" is the lesser news.
     *
     * A toast sits under a dialog and its scrim, so while one is up
     * this one waits: the payment dialog closes a moment after it
     * answers, and an alert stays until it is read.
     */
    function sayHeldEmails(data) {
        var held = data && data.held_emails;

        if (!held || !held.length || !window.TSSGToast) return;

        (function say() {
            if (dialogUp()) {
                window.setTimeout(say, HELD_WAIT_MS);
                return;
            }

            window.TSSGToast.show({ message: held.join(' '), wrap: true, duration: HELD_TOAST_MS });
        }());
    }

    // Every dialog is a .tssg-modal-overlay, hidden while it is
    // closed, and a sheet marks the body (TSSGDom.lockBodyScroll).
    function dialogUp() {
        return $('.tssg-modal-overlay:visible').length > 0 || $('body').hasClass('tssg-body-locked');
    }

    function post(action, payload, opts) {
        opts = opts || {};

        var body    = bodyFor(action, payload);
        var guarded = guards > 0;

        // Reauth's refusal is the guard's to answer, when there is one.
        function quiet(res) {
            return opts.silentFail || (guarded && asksAgain(res));
        }

        var doneFns   = [];
        var failFns   = [];
        var alwaysFns = [];

        function run(arr, args) {
            for (var i = 0; i < arr.length; i++) {
                try { arr[i].apply(null, args); } catch (e) { /* swallow */ }
            }
        }

        $.post(ajaxUrl(), body)
            .done(function (res) {
                if (res && res.success) {
                    run(doneFns, [res.data || {}, res]);
                } else {
                    if (!quiet(res)) {
                        backendErrorAlert(res, opts.errorFallback, opts.errorTitle);
                    }
                    run(failFns, [res, 'error']);
                }
                run(alwaysFns, [res]);

                // Last, so a dialog any handler opened is already up.
                if (res && res.success) sayHeldEmails(res.data);
            })
            .fail(function (jqXHR, textStatus) {
                // A backend error (AjaxException) returns a non-200 status
                // with the JSON envelope in responseJSON. A genuine network
                // failure has no parsed body.
                var res = jqXHR && jqXHR.responseJSON ? jqXHR.responseJSON : null;
                if (!quiet(res)) {
                    if (res) {
                        backendErrorAlert(res, opts.errorFallback, opts.errorTitle);
                    } else {
                        networkErrorAlert(textStatus);
                    }
                }
                // The request rides third, for a caller that words a
                // refusal no envelope came with by its status.
                run(failFns,   [res, textStatus, jqXHR]);
                run(alwaysFns, [res, textStatus]);
            });

        var thenable = {
            done:   function (fn) { doneFns.push(fn);   return thenable; },
            fail:   function (fn) { failFns.push(fn);   return thenable; },
            always: function (fn) { alwaysFns.push(fn); return thenable; },
        };
        return thenable;
    }

    /**
     * Open a TSSGModal.confirm and run fn on confirm.
     * Optional onCancel runs on cancel/close. If TSSGModal is
     * unavailable, fn runs directly without confirmation.
     */
    function confirmThen(modalOpts, fn, onCancel) {
        if (!window.TSSGModal) { fn(); return; }
        var opts = $.extend({}, modalOpts, {
            onConfirm: function () { fn(); },
        });
        if (typeof onCancel === 'function') opts.onCancel = onCancel;
        window.TSSGModal.confirm(opts);
    }

    /**
     * confirmThen + post shortcut. Returns the thenable from post().
     * Thenable callbacks attach AFTER user confirms.
     */
    function confirmPost(modalOpts, action, payload, opts) {
        var t = thenableStub();
        confirmThen(modalOpts, function () {
            t._wire(post(action, payload, opts));
        });
        return t;
    }

    function thenableStub() {
        var queued = { done: [], fail: [], always: [] };
        var real;
        var bound = false;
        var stub = {
            done:   function (fn) { bound ? real.done(fn)   : queued.done.push(fn);   return stub; },
            fail:   function (fn) { bound ? real.fail(fn)   : queued.fail.push(fn);   return stub; },
            always: function (fn) { bound ? real.always(fn) : queued.always.push(fn); return stub; },
        };
        stub._wire = function (t) {
            real = t; bound = true;
            queued.done.forEach(function (f)   { real.done(f); });
            queued.fail.forEach(function (f)   { real.fail(f); });
            queued.always.forEach(function (f) { real.always(f); });
        };
        return stub;
    }

    /**
     * Set a busy label on a control at the size the control has, and
     * answer the function that lifts the pin. The width is pinned
     * first; a label too wide for it is taken back, and the control
     * keeps its own words behind its disabled look while it waits.
     * $el is the control, or the label inside one.
     */
    function pinnedLabel($el, text) {
        var $control = $el.closest('button, a');
        if (!$control.length) $control = $el;

        var control = $control.get(0);
        var before  = $el.html();

        // Nothing to pin on a control that is not drawn: its size is
        // whatever it has when it shows.
        if (!control.offsetWidth) {
            $el.html(text);
            return function () {};
        }

        // Measured with its own words, then with the busy ones, both
        // before the browser paints: a busy label that would need
        // more room than the control has is taken back.
        var inline = control.style.width;
        var own    = $control.width();

        $el.html(text);
        if ($control.width() > own + 0.5) {
            $el.html(before);
        }
        $control.width(own);

        return function () {
            control.style.width = inline;
        };
    }

    /**
     * Give a control its busy label without changing its size: no
     * button grows or shrinks because its words did. For a caller
     * that restores the control itself, so it only swaps this in for
     * the .text() it had; the pin lifts by itself the next time the
     * control's words or its disabled state change, which is that
     * restore. text is set as html, as withBusy sets it. Returns
     * $el, so it chains where the .text() did.
     */
    function busyLabel($el, text) {
        if (!$el || !$el.length) return $el;

        var release = pinnedLabel($el, text);
        var control = $el.closest('button, a').get(0) || $el.get(0);

        if (!window.MutationObserver) {
            release();
            return $el;
        }

        // A caller may disable the control just after naming it
        // busy. What changes in this same turn is not its restore.
        var settled  = false;
        var observer = new MutationObserver(function () {
            if (!settled) return;
            observer.disconnect();
            release();
        });
        observer.observe(control, { attributes: true, attributeFilter: ['disabled'], childList: true, characterData: true, subtree: true });
        window.setTimeout(function () { settled = true; }, 0);

        return $el;
    }

    /**
     * Run fn while $btn is disabled and shows busyText. Restores
     * the original html on completion. busyText is set via .html()
     * so icons or markup survive, at the size the button has
     * (pinnedLabel()). fn must return a thenable; if it doesn't, the
     * button restores immediately so it never sticks.
     */
    function withBusy($btn, busyText, fn) {
        if (!$btn || !$btn.length) return fn();

        var originalHtml = $btn.data('busy-original-html');
        if (originalHtml === undefined) {
            originalHtml = $btn.html();
            $btn.data('busy-original-html', originalHtml);
        }

        $btn.prop('disabled', true);
        var release = pinnedLabel($btn, busyText);

        function restore() {
            $btn.prop('disabled', false).html(originalHtml);
            $btn.removeData('busy-original-html');
            release();
        }

        var t = fn();
        if (t && typeof t.always === 'function') {
            t.always(restore);
        } else {
            restore();
        }
        return t;
    }

    window.TSSGAjax = {
        post:              post,
        beacon:            beacon,
        confirmThen:       confirmThen,
        confirmPost:       confirmPost,
        withBusy:          withBusy,
        busyLabel:         busyLabel,
        networkErrorAlert: networkErrorAlert,
        ajaxUrl:           ajaxUrl,
        nonce:             nonce,
        message:           message,
        asksAgain:         asksAgain,
        underGuard:        underGuard,
        hexOf:             hexOf,
    };

}(window, jQuery));
