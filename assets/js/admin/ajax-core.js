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
 *   confirmThen(modalOpts, fn, onCancel)  TSSGModal.confirm + callback
 *   confirmPost(modalOpts, action, payload, opts)  shorthand
 *   withBusy($btn, busyText, fn)       run fn while button is busy
 *   networkErrorAlert(textStatus)      standard network/timeout alert
 *   ajaxUrl()                          resolved admin-ajax URL
 *   nonce(action)                      nonce from tssgNonces map
 *   message(res, fallback)             pull res.data.message or default
 *
 * post() opts:
 *   silentFail     bool   skip the auto-alert on failure
 *   errorTitle     string title for backend-error alert
 *   errorFallback  string fallback message when the response has none
 *
 * Requires: jQuery, TSSGModal (optional - falls back to window.alert)
 */

(function (window, $) {
    'use strict';

    var NET_ERR_TITLE   = 'Network Error';
    var NET_ERR_MSG     = 'Could not reach the server. Please try again.';
    var TIMEOUT_TITLE   = 'Request Timed Out';
    var TIMEOUT_MSG     = 'The request took too long. Check your connection and try again.';
    var GENERIC_ERR_MSG = 'The server returned an error. Please try again.';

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

    function post(action, payload, opts) {
        opts = opts || {};

        // Every call carries its handler's nonce and the public-AJAX
        // nonce: a handler that also serves client pages verifies the
        // latter beside the record token, whoever the caller is.
        var body = $.extend({
            action:      action,
            nonce:       nonce(action),
            _tssg_nonce: nonce('tssg_public_ajax'),
        }, payload || {});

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
                    if (!opts.silentFail) {
                        backendErrorAlert(res, opts.errorFallback, opts.errorTitle);
                    }
                    run(failFns, [res, 'error']);
                }
                run(alwaysFns, [res]);
            })
            .fail(function (jqXHR, textStatus) {
                // A backend error (AjaxException) returns a non-200 status
                // with the JSON envelope in responseJSON. A genuine network
                // failure has no parsed body.
                var res = jqXHR && jqXHR.responseJSON ? jqXHR.responseJSON : null;
                if (!opts.silentFail) {
                    if (res) {
                        backendErrorAlert(res, opts.errorFallback, opts.errorTitle);
                    } else {
                        networkErrorAlert(textStatus);
                    }
                }
                run(failFns,   [res, textStatus]);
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
     * Run fn while $btn is disabled and shows busyText. Restores
     * the original html on completion. busyText is set via .html()
     * so icons or markup survive. fn must return a thenable; if it
     * doesn't, the button restores immediately so it never sticks.
     */
    function withBusy($btn, busyText, fn) {
        if (!$btn || !$btn.length) return fn();

        var originalHtml = $btn.data('busy-original-html');
        if (originalHtml === undefined) {
            originalHtml = $btn.html();
            $btn.data('busy-original-html', originalHtml);
        }

        $btn.prop('disabled', true).html(busyText);

        function restore() {
            $btn.prop('disabled', false).html(originalHtml);
            $btn.removeData('busy-original-html');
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
        confirmThen:       confirmThen,
        confirmPost:       confirmPost,
        withBusy:          withBusy,
        networkErrorAlert: networkErrorAlert,
        ajaxUrl:           ajaxUrl,
        nonce:             nonce,
        message:           message,
    };

}(window, jQuery));
