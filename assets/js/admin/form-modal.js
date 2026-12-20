// assets/js/admin/form-modal.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGFormModal - lifecycle shell for form-style modals.
 *
 * bind(opts) returns { open, close, busy, feedback, isOpen }.
 *
 * opts:
 *   modal         jQuery  modal root
 *   backdrop      jQuery  backdrop element
 *   closeBtn      jQuery  X button
 *   swipe         jQuery  the card a swipe down closes on a phone,
 *                         as a sheet does (optional)
 *   cancelBtn     jQuery  Cancel button
 *   submitBtn     jQuery  Submit button
 *   feedback      jQuery  feedback wrap (.tssg-send-feedback shape)
 *   focusOnOpen   jQuery  element to focus on open
 *   resetForm     fn(extra)  called on open
 *   onSubmit      fn(api)    called when submit is clicked
 *   history       bool    join the overlay stack (default false)
 *   id            string  the modal's name in the stack (default
 *                         'tssg-form-modal-N')
 *
 * Returned API:
 *   open(extra)          show modal, run resetForm, focus
 *   close()              hide modal, clear feedback, clear busy;
 *                        returns a promise, resolved once the
 *                        modal's history entry is popped (at once
 *                        without history)
 *   busy(label|false)    submit-button busy state with label text
 *   feedback(msg, type)  show feedback via TSSGDom.flashFeedback
 *   isOpen()             true while the modal is showing
 *
 * With history: true the modal is one of TSSGOverlayStack's
 * overlays (modal-swipe.js), alongside the sheets TSSGModalSwipe
 * binds. Each open pushes one history entry tagged with its depth,
 * Back closes it only when the state popped to sits below that
 * depth, and Escape closes it only while it is the top of the
 * stack. X, Cancel and the backdrop hide it and step back over its
 * own entry, which is what close()'s promise waits on: a caller
 * that reloads, or closes the overlay beneath next, does so once
 * the step has landed. The page body stays scroll-locked while any
 * overlay is open.
 *
 * Without history the modal keeps no entry and Back leaves it
 * alone. Escape still closes it, unless an overlay has already
 * closed on that key press, and marks the press when it does.
 *
 * Requires: jQuery, TSSGDom; TSSGOverlayStack for history
 */

(function (window, $) {
    'use strict';

    // How long close() waits for its own popstate before resolving
    // anyway (a browser that never fires one for history.back()).
    var BACK_WAIT_MS = 500;

    // A swipe down that closes a modal on a phone, as a sheet's does
    // (modal-swipe.js), and how long its slide out takes.
    var SWIPE_CLOSE_PX = 100;
    var SWIPE_ANIM_MS  = 300;
    var PHONE          = '(max-width: 782px)';

    var counter = 0;

    function bind(opts) {
        var $modal     = opts.modal;
        var $backdrop  = opts.backdrop;
        var $closeBtn  = opts.closeBtn;
        var $cancelBtn = opts.cancelBtn;
        var $submitBtn = opts.submitBtn;
        var $feedback  = opts.feedback;
        var id         = opts.id || 'tssg-form-modal-' + (++counter);
        var stack      = window.TSSGOverlayStack || null;
        var useHistory = opts.history === true && stack !== null;

        if (!$modal || !$modal.length) {
            return { open: noop, close: resolved, busy: noop, feedback: noop, isOpen: stub };
        }

        var defaultSubmitHtml = $submitBtn ? $submitBtn.html() : '';

        var stacked       = false;  // on the overlay stack
        var historyPushed = false;  // this open holds a history entry
        var myDepth       = 0;
        var stepping      = null;   // a close's step back, until it lands

        var api = {
            open:     openModal,
            close:    function () { return closeModal(false); },
            busy:     setBusy,
            feedback: showFeedback,
            isOpen:   isOpen,
        };

        if ($closeBtn  && $closeBtn.length)  $closeBtn.on('click', api.close);
        if ($cancelBtn && $cancelBtn.length) $cancelBtn.on('click', api.close);
        if ($backdrop  && $backdrop.length)  $backdrop.on('click', api.close);
        if (opts.swipe && opts.swipe.length) bindSwipe(opts.swipe);

        // Escape: once per key press, and with history only while this
        // modal is the top of the stack.
        $(document).on('keydown.tssgFormModal', function (e) {
            if (e.key !== 'Escape' || !isOpen()) return;
            if (stack && stack.escapeHandled(e)) return;
            if (useHistory && !stack.isTop(id)) return;

            if (stack) stack.markEscapeHandled(e);
            closeModal(false);
        });

        // Browser back: close only when the entry popped to sits below
        // this modal's own. The step back of a close that already hid
        // it finds it closed.
        if (useHistory) {
            window.addEventListener('popstate', function (e) {
                var popped = (e.state && typeof e.state.depth === 'number') ? e.state.depth : 0;
                if (isOpen() && historyPushed && popped < myDepth) closeModal(true);
            });
        }

        if ($submitBtn && $submitBtn.length && typeof opts.onSubmit === 'function') {
            $submitBtn.on('click', function () { opts.onSubmit(api); });
        }

        function openModal(extra) {
            if (typeof opts.resetForm === 'function') opts.resetForm(extra);
            hideFeedback();
            $modal.prop('hidden', false);
            if (useHistory) enterStack();
            if (opts.focusOnOpen && opts.focusOnOpen.length) opts.focusOnOpen.focus();
        }

        // One entry per open: a second open() while showing keeps the
        // entry it has. Reopened before the last close's step back has
        // landed, the new entry waits for it, or that step would take
        // the new one.
        function enterStack() {
            if (stacked) return;

            stacked = true;
            myDepth = stack.push(id);
            window.TSSGDom.lockBodyScroll(true);

            if (stepping) {
                stepping.done(pushEntry);
            } else {
                pushEntry();
            }
        }

        function pushEntry() {
            if (!stacked || historyPushed) return;
            history.pushState({ tssgOverlay: id, depth: myDepth }, '');
            historyPushed = true;
        }

        // fromPopstate is true only from the popstate listener, whose
        // entry is already gone.
        function closeModal(fromPopstate) {
            $modal.prop('hidden', true);
            hideFeedback();
            setBusy(false);

            if (!useHistory) return resolved();

            var stepBack = historyPushed && fromPopstate !== true;

            stack.remove(id);
            stacked       = false;
            historyPushed = false;
            window.TSSGDom.lockBodyScroll(stack.depth() > 0);

            if (stepBack) return back();
            return stepping ? stepping.promise() : resolved();
        }

        // Step back over this modal's entry. Resolves on the popstate
        // that follows, or after BACK_WAIT_MS, whichever comes first.
        function back() {
            var step  = $.Deferred();
            var timer = 0;

            function landed() {
                window.removeEventListener('popstate', landed);
                window.clearTimeout(timer);
                if (stepping === step) stepping = null;
                step.resolve();
            }

            stepping = step;
            window.addEventListener('popstate', landed);
            timer = window.setTimeout(landed, BACK_WAIT_MS);
            history.back();

            return step.promise();
        }

        function isOpen() {
            return !$modal.prop('hidden');
        }

        // On a phone, where a form modal is a bottom sheet (header.css),
        // a swipe down closes the card: one that starts on its bar, or
        // in its body while the body is at its top, and travels
        // SWIPE_CLOSE_PX more down than across (MAIL.md, decision 157).
        // A swipe that starts in a textarea or a select is the field's.
        function bindSwipe($card) {
            var from = null;

            $card.addClass('tssg-modal-card--swipes');

            $card.on('touchstart', function (e) {
                var touch = e.originalEvent.touches[0];
                var $body = $(e.target).closest('.tssg-modal-body');

                from = null;

                if (!touch || !window.matchMedia(PHONE).matches) return;
                if ($body.length && $body[0].scrollTop > 5) return;
                if ($(e.target).closest('textarea, select').length) return;

                from = { x: touch.clientX, y: touch.clientY };
            });

            $card.on('touchend touchcancel', function (e) {
                var touch = e.originalEvent.changedTouches[0];
                var start = from;

                from = null;

                if (!start || !touch || e.type === 'touchcancel') return;

                var down   = touch.clientY - start.y;
                var across = Math.abs(touch.clientX - start.x);

                if (down < SWIPE_CLOSE_PX || across > down) return;

                $card.addClass('swipe-closing');
                window.setTimeout(function () {
                    $card.removeClass('swipe-closing');
                    closeModal(false);
                }, SWIPE_ANIM_MS);
            });
        }

        function setBusy(label) {
            if (!$submitBtn || !$submitBtn.length) return;
            if (label === false || label == null) {
                $submitBtn.prop('disabled', false).html(defaultSubmitHtml);
                return;
            }
            $submitBtn.prop('disabled', true).text(label);
        }

        function showFeedback(msg, type) {
            window.TSSGDom.flashFeedback($feedback, msg, type);
        }

        function hideFeedback() {
            if (!$feedback || !$feedback.length) return;
            $feedback.hide().find('.tssg-send-feedback-msg')
                .removeClass('is-success is-error is-info').text('');
        }

        return api;
    }

    function resolved() {
        return $.Deferred().resolve().promise();
    }

    function noop() {}
    function stub() { return false; }

    window.TSSGFormModal = { bind: bind };

}(window, jQuery));
