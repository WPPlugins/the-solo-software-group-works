// assets/js/admin/toast-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGToast - shared transient toast notifications.
 *
 * show(opts) posts a plain status message. undo(opts) posts the
 * same capsule with an Undo button attached, for the window after
 * a reversible action. Only one toast is visible at a time;
 * either call replaces whatever is on screen.
 *
 * The capsule spans the full bottom row and outranks the edit-page
 * actions pill, so it covers rather than collides. dismiss() fades
 * a toast out; callers that end one early should prefer it to
 * removing the element outright.
 *
 * opts:
 *   message   string   body text (default 'Done')
 *   duration  number   ms before auto-dismiss (default 5000)
 *   wrap      bool     show() only. Let a long message run onto
 *                      more lines instead of ending in an
 *                      ellipsis (a warning that has to be read);
 *                      the capsule grows to fit.
 *   onUndo    fn       undo() only. Receives ($toast) so the
 *                      caller can dismiss it once their AJAX
 *                      settles.
 *
 * Requires: jQuery
 */

(function (window, $) {
    'use strict';

    var DEFAULT_WINDOW = 5000;
    var FADE_MS        = 250;

    /**
     * Build and mount the capsule, replacing any toast already up.
     *
     * @param  {string} message
     * @returns {jQuery}
     */
    function mount(message) {
        $('.tssg-toast').remove();

        var $toast = $('<div class="tssg-toast" role="status" aria-live="polite"></div>');

        $toast.append(
            $('<span class="tssg-toast__message"></span>').text(message)
        );

        $('body').append($toast);

        window.requestAnimationFrame(function () {
            $toast.addClass('is-visible');
        });

        return $toast;
    }

    /**
     * Fade a toast out, then drop it.
     */
    function dismiss($toast) {
        if (!$toast || !$toast.length) return;

        $toast.removeClass('is-visible');

        window.setTimeout(function () { $toast.remove(); }, FADE_MS);
    }

    /**
     * Plain status toast. Auto-dismisses and offers no action.
     */
    function show(opts) {
        opts = opts || {};

        var $toast = mount(opts.message || 'Done');

        if (opts.wrap) $toast.addClass('tssg-toast--wrap');

        window.setTimeout(function () {
            dismiss($toast);
        }, opts.duration || DEFAULT_WINDOW);

        return $toast;
    }

    /**
     * Status toast with an Undo button. The button fires once;
     * after that the caller owns dismissal, since only it knows
     * when the reversal finished.
     */
    function undo(opts) {
        opts = opts || {};

        var $toast   = mount(opts.message || 'Removed');
        var $btn     = $('<button type="button" class="tssg-toast__btn">Undo</button>');
        var consumed = false;
        var hideTimer;

        $toast.append($btn);

        $btn.on('click', function () {
            if (consumed) return;
            consumed = true;
            window.clearTimeout(hideTimer);
            $btn.prop('disabled', true);
            if (typeof opts.onUndo === 'function') {
                opts.onUndo($toast);
            }
        });

        hideTimer = window.setTimeout(function () {
            if (!consumed) dismiss($toast);
        }, opts.duration || DEFAULT_WINDOW);

        return $toast;
    }

    window.TSSGToast = {
        show:    show,
        undo:    undo,
        dismiss: dismiss,
    };

}(window, jQuery));
