// assets/js/admin/modal-swipe.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGModalSwipe - browser-back close + swipe-to-close for
 * full-screen modals and sheets. Used by doc-preview, file-modal
 * and the calendar's detail sheet.
 *
 * bind(opts) returns { open, close, drop, isOpen, bindIframeTouch }.
 * drop() hides without stepping back, for an overlay whose history
 * entry is already gone: a page handed back from the browser's
 * back/forward cache after a link replaced that entry.
 *
 * opts:
 *   id              string  the overlay's name in the stack
 *                           (default 'tssg-overlay-N')
 *   modal           jQuery  modal root (visibility owner)
 *   scrollable      jQuery  scrollable inner element used for
 *                           swipe distance + edge detection
 *   swipeTarget     jQuery  element the swipe-out class is added
 *                           to (the animated panel). Defaults to
 *                           scrollable; pass the content element
 *                           when it differs from the scroller.
 *   swipeClass      string  class added to swipeTarget during the
 *                           swipe-out animation (default
 *                           'swipe-closing')
 *   touchExclude    string  CSS selector inside scrollable; touch
 *                           events that originate inside a match
 *                           are ignored (e.g. an editable info
 *                           panel that should accept its own
 *                           gestures)
 *   onOpen          fn      called after modal becomes visible
 *   onClose         fn(fromPopstate) called before modal hides
 *   horizontalSwipe fn(dir) optional handler for left/right
 *                           swipes (file gallery nav). direction
 *                           = 'next' | 'prev'.
 *
 * Overlay stack (window.TSSGOverlayStack):
 *   push(id)             add an open overlay on top; returns its
 *                        depth (1-based)
 *   remove(id)           take an overlay out, wherever it sits
 *   isTop(id)            true when id is the topmost open overlay
 *   depth()              how many overlays are open
 *   escapeHandled(e)     true when an overlay already closed on
 *                        this Escape press
 *   markEscapeHandled(e) record that one did
 *
 * Each open pushes one history entry tagged with its place in the
 * stack, {tssgOverlay: id, depth: n}. On popstate an open overlay
 * closes only when the state popped to sits below its own depth
 * (an untagged state counts as 0, the page), so Back closes the top
 * one and leaves the rest. An overlay that closes itself (X, scrim,
 * swipe, Escape) hides and calls history.back() once for its own
 * entry; the popstate that follows is at its depth minus one, which
 * no overlay beneath it answers. Escape closes only the top of the
 * stack, and marks the event so a second listener in the same
 * dispatch does not close the one beneath. The page body stays
 * scroll-locked while any overlay is open.
 *
 * TSSGFormModal's opt-in history (the schedule modal, the move
 * sheet, the meeting modal) joins this same stack, so its overlays
 * and these close in order, and every form modal checks the same
 * Escape mark.
 *
 * Vertical swipe at top-of-scroll (downward) or bottom-of-scroll
 * (upward) closes the modal. Threshold is 100px to avoid
 * fighting native scroll. Horizontal swipes (when handler is
 * provided) require 50px and beat vertical when |dx| > |dy|.
 *
 * Touch listeners bind to the scrollable element. iframe-inner
 * binding is the caller's job; see bindIframeTouch().
 *
 * Requires: jQuery, TSSGDom
 */

(function (window, $) {
    'use strict';

    var SWIPE_CLOSE_PX = 100;
    var SWIPE_NAV_PX   = 50;
    var ANIM_MS        = 300;

    // Open overlays, bottom first. Ids, not elements, so a modal and
    // a form modal from another library share one order.
    var stack   = [];
    var counter = 0;

    var OverlayStack = {
        push: function (id) {
            OverlayStack.remove(id);
            stack.push(id);
            return stack.length;
        },
        remove: function (id) {
            var i = stack.indexOf(id);
            if (i !== -1) stack.splice(i, 1);
        },
        isTop: function (id) {
            return stack.length > 0 && stack[stack.length - 1] === id;
        },
        depth: function () {
            return stack.length;
        },

        // The flag rides the native event, which every listener in
        // the dispatch shares, jQuery or not.
        escapeHandled: function (e) {
            var native = e.originalEvent || e;
            return native.tssgOverlayClosed === true;
        },
        markEscapeHandled: function (e) {
            var native = e.originalEvent || e;
            native.tssgOverlayClosed = true;
        },
    };

    function bind(opts) {
        var $modal      = opts.modal;
        var $scrollable = opts.scrollable;
        var swipeClass  = opts.swipeClass || 'swipe-closing';
        var excludeSel  = opts.touchExclude || '';
        var id          = opts.id || 'tssg-overlay-' + (++counter);

        if (!$modal || !$modal.length) {
            return { open: noop, close: noop, drop: noop, isOpen: stub, bindIframeTouch: noop };
        }

        // The animated panel may differ from the scrollable inner
        // element (e.g. the preview modal scrolls a body inside a
        // fixed content frame). The swipe-out class must land on the
        // element the CSS animates.
        var $swipeTarget = (opts.swipeTarget && opts.swipeTarget.length)
            ? opts.swipeTarget
            : $scrollable;

        var historyPushed   = false;
        var myDepth         = 0;
        var touchStartX     = 0;
        var touchStartY     = 0;
        var startedAtTop    = false;
        var startedAtBottom = false;

        function openModal() {
            $modal.show();
            TSSGDom.lockBodyScroll(true);

            // One entry per open: a second open() while showing (a new
            // file in the same lightbox) keeps the entry it has.
            if (!historyPushed) {
                myDepth = OverlayStack.push(id);
                history.pushState({ tssgOverlay: id, depth: myDepth }, '');
                historyPushed = true;
            }

            if (typeof opts.onOpen === 'function') opts.onOpen();
        }

        // fromPopstate is true only from the popstate listener. The
        // public close() never passes it on, so a close bound
        // straight to a click handler (which hands it the event)
        // still steps back over its own entry.
        function closeModal(fromPopstate) {
            var popped = fromPopstate === true;

            if (typeof opts.onClose === 'function') opts.onClose(popped);

            $modal.hide();
            OverlayStack.remove(id);
            TSSGDom.lockBodyScroll(OverlayStack.depth() > 0);

            if (historyPushed && !popped) history.back();
            historyPushed = false;
        }

        function closeWithSwipe() {
            $swipeTarget.addClass(swipeClass);
            setTimeout(function () {
                $swipeTarget.removeClass(swipeClass);
                closeModal();
            }, ANIM_MS);
        }

        function isOpen() { return $modal.is(':visible'); }

        // Browser back: close only when the entry popped to sits
        // below this overlay's own.
        window.addEventListener('popstate', function (e) {
            var popped = (e.state && typeof e.state.depth === 'number') ? e.state.depth : 0;
            if (isOpen() && historyPushed && popped < myDepth) closeModal(true);
        });

        // Escape: the top overlay only, and only once per key press.
        $(document).on('keydown.tssgModalSwipe', function (e) {
            if (e.key !== 'Escape' || !isOpen()) return;
            if (OverlayStack.escapeHandled(e) || !OverlayStack.isTop(id)) return;

            OverlayStack.markEscapeHandled(e);
            closeModal();
        });

        // Touch
        if ($scrollable && $scrollable.length) {
            $scrollable.on('touchstart', function (e) {
                if (excluded(e.target)) return;
                var t = e.originalEvent.changedTouches[0];
                touchStartX = t.screenX;
                touchStartY = t.screenY;
                captureEdges();
            });

            $scrollable.on('touchend', function (e) {
                if (excluded(e.target)) return;
                var t  = e.originalEvent.changedTouches[0];
                var dx = t.screenX - touchStartX;
                var dy = t.screenY - touchStartY;

                if (Math.abs(dx) > Math.abs(dy)) {
                    handleHorizontal(dx);
                } else {
                    handleVertical(dy);
                }
            });
        }

        function excluded(target) {
            return excludeSel && $(target).closest(excludeSel).length > 0;
        }

        function handleHorizontal(dx) {
            if (typeof opts.horizontalSwipe !== 'function') return;
            if (Math.abs(dx) < SWIPE_NAV_PX) return;
            opts.horizontalSwipe(dx < 0 ? 'next' : 'prev');
        }

        // Snapshot which scroll edge a gesture starts from. A swipe only
        // closes when it begins pinned at that edge, so scrolling down to
        // reach bottom-anchored content (e.g. the signature block) never
        // triggers a close on arrival.
        function captureEdges() {
            var el = $scrollable && $scrollable[0];
            if (!el) {
                startedAtTop    = true;
                startedAtBottom = false;
                return;
            }
            startedAtTop    = el.scrollTop <= 5;
            startedAtBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 5;
        }

        function handleVertical(dy) {
            if (Math.abs(dy) < SWIPE_CLOSE_PX) return;

            // Gate on where the gesture STARTED, not where it ended.
            if ((dy > 0 && startedAtTop) || (dy < 0 && startedAtBottom)) {
                closeWithSwipe();
            }
        }

        return {
            open:   function () { openModal(); },
            close:  function () { closeModal(false); },
            drop:   function () { closeModal(true); },
            isOpen: isOpen,
            /**
             * Attach the same swipe-to-close behavior to an
             * iframe's inner document so swipes started inside
             * an iframe still close the modal. Caller invokes
             * after iframe load.
             */
            bindIframeTouch: function (iframe) {
                try {
                    var doc = iframe.contentDocument || iframe.contentWindow.document;
                    if (!doc) return;

                    doc.addEventListener('touchstart', function (e) {
                        touchStartX = e.changedTouches[0].screenX;
                        touchStartY = e.changedTouches[0].screenY;
                        captureEdges();
                    }, { passive: true });

                    doc.addEventListener('touchend', function (e) {
                        var dx = e.changedTouches[0].screenX - touchStartX;
                        var dy = e.changedTouches[0].screenY - touchStartY;
                        if (Math.abs(dx) > Math.abs(dy)) {
                            handleHorizontal(dx);
                        } else {
                            handleVertical(dy);
                        }
                    }, { passive: true });
                } catch (e) {
                    // Cross-origin iframe -- ignore.
                }
            },
        };
    }

    function noop() {}
    function stub() { return false; }

    window.TSSGOverlayStack = OverlayStack;
    window.TSSGModalSwipe   = { bind: bind };

}(window, jQuery));
