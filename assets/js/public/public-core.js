// assets/js/public/public-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGPublic - shared helpers for public/client-facing pages.
 *
 * Vanilla. No jQuery. Public pages are custom-rendered (template_redirect
 * + exit) and do not load admin cores like TSSGAjax or TSSGModal.
 *
 * Public API (window.TSSGPublic):
 *
 *   cfg()                              Page config (window.tssgPageConfig), cached
 *   ajaxUrl()                          Resolved admin-ajax URL (cfg.ajaxUrl -> ajaxurl fallback)
 *   post(action, payload, opts)        fetch-based POST, returns Promise of parsed JSON
 *   submit(opts)                       post() wrapped in the busy + feedback lifecycle
 *   message(res, fallback)             Server message off a response envelope
 *   setBusy(btn, busy, opts)           opts: { busyText, doneText }
 *   showFeedback(el, msg, type)        type: 'success' | 'error' | 'info'
 *   hideFeedback(el)
 *   token()                            Convenience: cfg().token
 *
 * post() opts:
 *   publicToken     string   appended as 'public_token' for nopriv handlers
 *   asFormData      bool     send as FormData (default true). Some handlers want URLSearchParams; set false.
 *   credentials     string   fetch credentials mode (default 'same-origin')
 *
 * Every post carries the page nonce (cfg().nonce) as '_tssg_nonce'
 * beside the token; a stale one is answered with the reload message
 * the envelope already surfaces.
 *
 * Returned Promise resolves to the parsed JSON envelope { success, data } from
 * wp_send_json_*. Rejection only happens on network failure or invalid JSON.
 *
 * Page config arrives as window.tssgPageConfig, an inline script the
 * controller attaches to this file's handle (PublicAssets::config())
 * so it prints just ahead of it. Nothing here reads the DOM for config.
 *
 * Requires: nothing.
 */

(function () {
    'use strict';

    var _cfgCache = null;

    function cfg() {
        if (_cfgCache !== null) return _cfgCache;

        var c = window.tssgPageConfig;
        _cfgCache = (c && typeof c === 'object') ? c : {};
        return _cfgCache;
    }

    function ajaxUrl() {
        var c = cfg();
        return c.ajaxUrl
            || (window.tssgPublic && window.tssgPublic.ajaxurl)
            || window.ajaxurl
            || '/wp-admin/admin-ajax.php';
    }

    function token() {
        return cfg().token || '';
    }

    /**
     * Resolve a target to an HTMLElement. Accepts an Element, a selector
     * string, or null/undefined.
     */
    function resolveEl(target) {
        if (!target) return null;
        if (target instanceof Element) return target;
        if (typeof target === 'string') return document.querySelector(target);
        return null;
    }

    function post(action, payload, opts) {
        opts = opts || {};
        payload = payload || {};

        var url   = opts.ajaxUrl || ajaxUrl();
        var nonce = cfg().nonce || '';

        var body = opts.asFormData !== false ? new FormData() : new URLSearchParams();
        body.append('action', action);
        if (nonce) body.append('_tssg_nonce', nonce);
        if (opts.publicToken) body.append('public_token', opts.publicToken);
        Object.keys(payload).forEach(function (k) {
            body.append(k, payload[k]);
        });

        return fetch(url, {
            method:      'POST',
            body:        body,
            credentials: opts.credentials || 'same-origin',
        }).then(function (r) { return r.json(); });
    }

    /**
     * Toggle a button into a busy state. Stores original text on the
     * first call so the restore survives icon markup. opts:
     *   busyText  shown while busy (default 'Processing...')
     *   doneText  shown after restore (defaults to original text)
     */
    function setBusy(target, busy, opts) {
        var el = resolveEl(target);
        if (!el) return;

        opts = opts || {};

        if (busy) {
            if (!el.dataset.busyOriginal) {
                el.dataset.busyOriginal = el.textContent;
            }
            el.disabled = true;
            if (opts.busyText) el.textContent = opts.busyText;
            el.classList.add('is-busy');
        } else {
            el.disabled = false;
            var restore = opts.doneText || el.dataset.busyOriginal;
            if (restore !== undefined) el.textContent = restore;
            delete el.dataset.busyOriginal;
            el.classList.remove('is-busy');
        }
    }

    /**
     * Show a one-shot feedback message inside the target. Adds an
     * is-{type} modifier and reveals the element. Caller is responsible
     * for hiding (or calling hideFeedback later).
     */
    function showFeedback(target, msg, type) {
        var el = resolveEl(target);
        if (!el) return;

        type = type || 'info';

        el.textContent = msg || '';
        el.classList.remove('is-success', 'is-error', 'is-info', 'is-warning');
        el.classList.add('is-' + type);
        el.hidden = false;
    }

    function hideFeedback(target) {
        var el = resolveEl(target);
        if (!el) return;
        el.textContent = '';
        el.hidden = true;
    }

    /**
     * Server-supplied message off a wp_send_json_* envelope, or the
     * caller's fallback when the response carries none.
     */
    function message(res, fallback) {
        return (res && res.data && res.data.message) || fallback;
    }

    /**
     * post() wrapped in the lifecycle every public action shares:
     * button busy on the way out, the server's own error text on a
     * failed envelope, a network line on a rejected fetch.
     *
     * The button is released before onSuccess runs so a flow that
     * navigates away can leave it alone, while one that stays on the
     * page can lock or relabel it. Returns the promise so callers can
     * chain their own tail.
     *
     * opts:
     *   action       string   AJAX action name (required)
     *   payload      object   POST fields
     *   publicToken  string   token auth for nopriv handlers
     *   button       Element | selector
     *   feedback     Element | selector
     *   busyText     string   default 'Processing...'
     *   errorText    string   fallback when the server sends none
     *   onSuccess    fn(data, res)
     */
    function submit(opts) {
        opts = opts || {};

        var errorText = opts.errorText || 'Request failed. Please try again.';

        setBusy(opts.button, true, { busyText: opts.busyText || 'Processing...' });
        hideFeedback(opts.feedback);

        return post(opts.action, opts.payload, {
            publicToken: opts.publicToken,
        })
            .then(function (res) {
                setBusy(opts.button, false);

                if (!res || !res.success) {
                    showFeedback(opts.feedback, message(res, errorText), 'error');
                    return res;
                }

                if (typeof opts.onSuccess === 'function') {
                    opts.onSuccess(res.data || {}, res);
                }

                return res;
            })
            .catch(function (err) {
                setBusy(opts.button, false);
                showFeedback(opts.feedback, 'Network error. Please try again.', 'error');
                return null;
            });
    }

    window.TSSGPublic = {
        cfg:          cfg,
        ajaxUrl:      ajaxUrl,
        token:        token,
        post:         post,
        submit:       submit,
        message:      message,
        setBusy:      setBusy,
        showFeedback: showFeedback,
        hideFeedback: hideFeedback,
    };

})();
