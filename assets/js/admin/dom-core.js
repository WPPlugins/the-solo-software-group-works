// assets/js/admin/dom-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGDom - DOM and string helpers shared across admin JS.
 *
 * Also holds the outside-click dismissal registry, so every panel
 * that can be left open closes the same way from one binding.
 *
 * Requires: jQuery
 */

(function (window, $) {
    'use strict';

    var ENT = {
        '&': '&amp;', '<': '&lt;', '>': '&gt;',
        '"': '&quot;', "'": '&#39;',
    };

    // Panels registered through dismissOnOutside, and whether the
    // single document binding that serves them is in place.
    var dismissables = [];
    var dismissBound = false;

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, function (c) { return ENT[c]; });
    }

    function escapeAttr(str) {
        return escapeHtml(str);
    }

    /**
     * Write text to the clipboard. Returns Promise<boolean>.
     * Falls back to a hidden textarea + execCommand on older mobile
     * browsers and non-HTTPS contexts where navigator.clipboard is
     * unavailable.
     */
    function copyToClipboard(text) {
        if (window.navigator
            && window.navigator.clipboard
            && window.navigator.clipboard.writeText
            && window.isSecureContext !== false
        ) {
            return window.navigator.clipboard.writeText(text)
                .then(function () { return true; })
                .catch(function () { return execCommandCopy(text); });
        }
        return Promise.resolve(execCommandCopy(text));
    }

    function execCommandCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.className = 'tssg-copy-fallback';
        document.body.appendChild(ta);
        ta.select();

        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(ta);
        return ok;
    }

    /**
     * Reload the page preserving the query string. Avoids the Firefox/iOS
     * quirk where location.reload() drops the search component or re-POSTs.
     */
    function reloadPage() {
        window.location.href =
            window.location.pathname + window.location.search;
    }

    /**
     * Flash a one-shot status message inside a feedback wrapper.
     * Wrapper must contain a .tssg-send-feedback-msg span.
     *
     * @param {jQuery} $wrap     feedback wrapper
     * @param {string} msg       message text
     * @param {string} type      success | info | error
     * @param {number} hideAfter ms before clearing. Omit for the
     *                           default: 4000 for success and info,
     *                           never for error.
     */
    function flashFeedback($wrap, msg, type, hideAfter) {
        if (!$wrap || !$wrap.length) return;

        var $msg = $wrap.find('.tssg-send-feedback-msg');
        if (!$msg.length) $msg = $wrap;

        // A hide queued for the previous message would cut this one
        // short, so it is cancelled before the new timer is set.
        clearTimeout($wrap.data('tssg-hide-timer'));

        $msg.text(msg)
            .removeClass('is-success is-info is-error')
            .addClass('is-' + type);

        $wrap.stop(true, true).show();

        // Errors persist by default: a message the operator has to
        // act on should not vanish while they are reading it. A
        // caller whose error is purely informational passes its own
        // duration to opt into clearing.
        var ms = hideAfter;
        if (ms === undefined && (type === 'success' || type === 'info')) {
            ms = 4000;
        }

        if (ms) {
            $wrap.data('tssg-hide-timer', setTimeout(function () {
                $wrap.fadeOut(300);
            }, ms));
        }
    }

    /**
     * Briefly swap a button's html to a confirm message, then
     * restore. Survives icon markup. Idempotent on rapid clicks --
     * stores the original html on the first call only.
     *
     * @param {jQuery} $btn
     * @param {string} text        message to show
     * @param {object} opts        optional { duration, iconClass }
     *   duration   ms before restore (default 1500)
     *   iconClass  dashicon class to prepend (e.g. 'dashicons-yes')
     */
    function flashButton($btn, text, opts) {
        if (!$btn || !$btn.length) return;
        opts = opts || {};

        if ($btn.data('flashing')) return;
        $btn.data('flashing', true);

        var original = $btn.data('flash-original-html');
        if (original === undefined) {
            original = $btn.html();
            $btn.data('flash-original-html', original);
        }

        var safe = escapeHtml(text);
        var html = opts.iconClass
            ? '<span class="dashicons ' + escapeAttr(opts.iconClass) + '"></span> ' + safe
            : safe;

        $btn.html(html);

        setTimeout(function () {
            $btn.html(original);
            $btn.removeData('flashing');
            $btn.removeData('flash-original-html');
        }, opts.duration || 1500);
    }

    /**
     * Toggle a body-level scroll lock used by full-screen modals.
     * Adds .tssg-body-locked instead of setting overflow inline.
     */
    function lockBodyScroll(locked) {
        $('body').toggleClass('tssg-body-locked', !!locked);
    }

    /**
     * Close an open panel when a click lands outside it, or on Escape.
     *
     * Callers say what open and closed mean, so a <details> disclosure
     * and a JS-toggled panel register the same way. One document
     * binding serves every registration rather than each panel adding
     * its own.
     *
     * @param {Object}       opts
     * @param {Array|string} opts.within  selectors or elements that count
     *                                    as inside. Include the trigger, or
     *                                    its own click closes what it just
     *                                    opened.
     * @param {Function}     opts.isOpen  true while the panel is showing
     * @param {Function}     opts.close   closes the panel
     */
    function dismissOnOutside(opts) {
        dismissables.push({
            within: [].concat(opts.within),
            isOpen: opts.isOpen,
            close:  opts.close,
        });

        if (dismissBound) return;
        dismissBound = true;

        $(document).on('click', function (e) {
            dismissables.forEach(function (entry) {
                if (entry.isOpen() && !isWithin(entry.within, e.target)) {
                    entry.close();
                }
            });
        });

        $(document).on('keydown', function (e) {
            if (e.key !== 'Escape') return;

            dismissables.forEach(function (entry) {
                if (entry.isOpen()) entry.close();
            });
        });
    }

    /**
     * Whether a click target sits inside any of the given roots.
     * Resolved per event so panels that re-render still match.
     */
    function isWithin(roots, target) {
        return roots.some(function (root) {
            var $root = $(root);
            return $root.is(target) || $root.has(target).length > 0;
        });
    }

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function formatDateISO(d) {
        if (!(d instanceof Date)) d = new Date(d);
        if (isNaN(d)) return '';
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }

    function formatDateHuman(d) {
        if (!(d instanceof Date)) d = new Date(d);
        if (isNaN(d)) return '';
        return d.toLocaleDateString('en-US', {
            year: 'numeric', month: 'long', day: 'numeric',
        });
    }

    function formatDateShort(d) {
        if (!(d instanceof Date)) d = new Date(d);
        if (isNaN(d)) return '';
        return d.toLocaleDateString('en-US', {
            month: 'short', day: 'numeric', year: 'numeric',
        });
    }

    /**
     * Whether an ISO date's year is still being typed. A date input
     * typed at the keyboard reads "0202-03-12" on the way to 2026: a
     * calendar date in its own right and nobody's meaning. Autosave
     * does not send one (save-core.js) and nothing is derived from
     * one (date-preset.js).
     */
    function unfinishedYear(iso) {
        return /^0\d{3}-/.test(String(iso || ''));
    }

    window.TSSGDom = {
        escapeHtml:       escapeHtml,
        escapeAttr:       escapeAttr,
        copyToClipboard:  copyToClipboard,
        reloadPage:       reloadPage,
        flashFeedback:    flashFeedback,
        flashButton:      flashButton,
        lockBodyScroll:   lockBodyScroll,
        dismissOnOutside: dismissOnOutside,
        formatDateISO:    formatDateISO,
        formatDateHuman:  formatDateHuman,
        formatDateShort:  formatDateShort,
        unfinishedYear:   unfinishedYear,
    };

}(window, jQuery));
