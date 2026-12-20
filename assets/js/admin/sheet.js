// assets/js/admin/sheet.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGSheet - the sheet <x-tssg.sheet> draws: a panel that slides up
 * over a phone's page and stands as a card at a desk.
 *
 * A sheet is one of TSSGOverlayStack's overlays, shown through
 * TSSGModalSwipe: Back, Escape, the scrim, Close and a swipe down
 * close it, and the page behind it does not scroll.
 *
 * A docked sheet (data-sheet-dock) is that on a phone only. At a
 * desk it is not an overlay: it stands at the foot of the page with
 * no scrim, takes no history entry and locks nothing, so the page
 * behind it stays in reach. Close closes it, and so does Escape
 * while focus is inside it and nothing modal is open over the page.
 * Which of the two an open sheet is, is settled as it opens; a
 * window resized across the breakpoint while it is open keeps the
 * one it opened as until it is closed.
 *
 * On a phone an open sheet's foot rests on the keyboard: while one is
 * open the page asks the browser to let the keyboard resize the
 * layout, and where a browser does not, the sheet stands in what is
 * measured to be in view (What a phone shows, below; sheet.css;
 * MAIL.md, decision 216).
 *
 * Handles:
 *   - [data-sheet-close]: the scrim, the bar's button and anything
 *     in the body that carries it
 *   - focus: into the sheet as it opens ([data-sheet-focus] or
 *     [autofocus] in the body, else the title, else the panel), back
 *     to where it was as it closes
 *   - a sheet opened on a press whose first field comes after it
 *     (open(id, {keyboard: true})): focus rests in an input of the
 *     sheet's own, the keeper, so a phone raises its keyboard on the
 *     press, the only focus it raises one for, and the page moves
 *     focus to the field once it is there (MAIL.md, decision 217)
 *   - a body fetched on demand: fill() puts it in and tells the
 *     scripts of what arrived
 *   - a swipe that starts on a frame in the body, which a touch
 *     never carries out to the page (a sealed frame announces its
 *     document with tssg:sealed-frame:load)
 *
 * Events, triggered on the sheet's element:
 *   tssg:sheet:open    it is showing
 *   tssg:sheet:close   it is about to hide; {popped: true} from Back
 *   tssg:sheet:filled  fill() put a new body in; carries the body
 *   tssg:sheet:fit     on a phone, the room it stands in changed: a
 *                      keyboard came or went
 *
 * Public API (window.TSSGSheet), a sheet named by its id:
 *   open(id, how)      show it; how {keyboard: true} holds a phone's
 *                      keyboard for a field still on its way
 *   close(id)          hide it
 *   fill(id, html)     replace its body, then tssg:sheet:filled
 *   title(id, text)    set the bar's title; empty hides it
 *   isOpen(id)         true while it is showing
 *   bind(sheet, opts)  for a page with wishes of its own, before the
 *                      first open; returns the sheet's handle
 *                      {open, close, drop, isOpen, isDocked, fill,
 *                      title}. drop() hides without stepping back,
 *                      as TSSGModalSwipe's does.
 *
 * bind opts:
 *   id            string  the sheet's name in the overlay stack
 *                         (default: its element's id)
 *   touchExclude  string  selector in the panel whose touches never
 *                         swipe the sheet shut (a signature pad)
 *   focus         bool    false: the page moves focus in itself
 *   restoreFocus  bool    false: the page puts focus back itself
 *   onOpen        fn      after the sheet shows
 *   onClose       fn(fromPopstate) before it hides
 *
 * Requires: jQuery, TSSGModalSwipe and TSSGOverlayStack
 *           (modal-swipe.js)
 */

(function (window, $) {
    'use strict';

    var SHEET_SEL = '[data-sheet]';
    var DATA_KEY  = 'tssgSheet';

    // Where a docked sheet stops being a bottom sheet and stands as
    // a card. WordPress's own breakpoint, as in sheet.css.
    var DESK_MQ = '(min-width: 783px)';

    // What bind() answers for a sheet that is not on the page, so a
    // caller's handle needs no guard.
    var MISSING = {
        open:      noop,
        close:     noop,
        drop:      noop,
        isOpen:    never,
        isDocked:  never,
        fill:      noop,
        title:     noop,
        bindFrame: noop,
    };

    function noop() {}
    function never() { return false; }

    // -- Lookup

    function find(ref) {
        if (typeof ref === 'string') return $(document.getElementById(ref));

        return $(ref).first();
    }

    // The handle of a sheet on the page, bound on first use.
    function handleOf(ref) {
        var $sheet = find(ref);

        if (!$sheet.length || !$sheet.is(SHEET_SEL)) return null;

        return $sheet.data(DATA_KEY) || bind($sheet);
    }

    // -- One sheet

    function bind(ref, opts) {
        var $sheet = find(ref);

        if (!$sheet.length) return MISSING;

        var bound = $sheet.data(DATA_KEY);
        if (bound) return bound;

        opts = opts || {};

        var $panel = $sheet.children('[data-sheet-panel]');
        var $body  = $panel.children('[data-sheet-body]');
        var $title = $panel.find('[data-sheet-title]').first();
        var docked   = false;  // open as a card at a desk, not an overlay
        var opener   = null;   // where focus was as the sheet opened
        var shutting = false;  // a close is running and the sheet not yet hidden

        var swipe = window.TSSGModalSwipe.bind({
            id:           opts.id || $sheet.attr('id'),
            modal:        $sheet,
            scrollable:   $panel,
            swipeTarget:  $panel,
            swipeClass:   'swipe-closing',
            touchExclude: opts.touchExclude || '',
            onClose:      closing,
        });

        function standsDocked() {
            return $sheet.is('[data-sheet-dock]') && window.matchMedia(DESK_MQ).matches;
        }

        function isOpen() {
            return swipe.isOpen();
        }

        function open(how) {
            if (isOpen()) return;

            opener = document.activeElement;
            docked = standsDocked();

            $sheet.attr('aria-modal', docked ? 'false' : 'true');

            if (docked) {
                $sheet.show();
            } else {
                swipe.open();
            }

            fit();

            $body.find('iframe').each(function () { bindFrame(this); });

            if (typeof opts.onOpen === 'function') opts.onOpen();
            $sheet.trigger('tssg:sheet:open');

            if (opts.focus !== false) focusIn(!!how && how.keyboard === true);
        }

        // A close asked for while one runs, by a listener of the
        // sheet's own close event, is that same close: a second would
        // step back over history a second time, and Back on a sheet
        // over the email modal would close the modal too.
        function close() {
            if (!isOpen() || shutting) return;

            if (!docked) {
                swipe.close();
                return;
            }

            closing(false);
            $sheet.hide();
        }

        // For a sheet whose history entry is already gone.
        function drop() {
            if (!isOpen() || shutting) return;

            if (!docked) {
                swipe.drop();
                return;
            }

            close();
        }

        // Runs while the sheet still shows, before either kind hides.
        function closing(fromPopstate) {
            var popped = fromPopstate === true;
            var back   = opener;

            opener   = null;
            docked   = false;
            shutting = true;

            fit($sheet[0]);

            try {
                if (typeof opts.onClose === 'function') opts.onClose(popped);
                $sheet.trigger('tssg:sheet:close', [{ popped: popped }]);
            } finally {
                shutting = false;
            }

            if (opts.restoreFocus === false || !back || back === document.body) return;
            if ($.contains(document.documentElement, back)) back.focus();
        }

        function focusIn(hold) {
            var $target = $body.find('[data-sheet-focus], [autofocus]').filter(':visible').first();

            $panel.find('.tssg-sheet__keeper').remove();

            if (!$target.length && hold) $target = keeper();
            if (!$target.length && $title.is(':visible')) $target = $title;
            if (!$target.length) $target = $panel;

            if (!$target.is(':input, a[href], [tabindex]')) $target.attr('tabindex', '-1');

            $target.trigger('focus');
        }

        // The input that only holds a phone's keyboard. It stands in
        // the bar, so nothing scrolls to reach it, says the sheet's
        // title to a screen reader, and is gone as focus leaves it.
        function keeper() {
            var input = document.createElement('input');

            input.type      = 'text';
            input.className = 'tssg-sheet__keeper';
            input.tabIndex  = -1;
            input.setAttribute('autocomplete', 'off');
            input.setAttribute('autocapitalize', 'off');
            input.setAttribute('aria-label', $title.text());

            $(input).one('blur', function () { $(this).remove(); });

            return $(input).appendTo($panel.children('.tssg-sheet__bar'));
        }

        function fill(html) {
            if (typeof html === 'string') {
                $body.html(html);
            } else {
                $body.empty().append(html);
            }

            $sheet.trigger('tssg:sheet:filled', [$body[0]]);
        }

        function setTitle(text) {
            var words = String(text == null ? '' : text);

            $title.text(words).toggle(words !== '');
            $sheet.toggleClass('tssg-sheet--titled', words !== '');
        }

        // A frame's document takes its own touches, so the swipe is
        // bound inside it, once per document: a frame redrawn loads a
        // new one. A frame the page cannot reach is left alone.
        function bindFrame(frame) {
            var doc = null;

            try {
                doc = frame.contentDocument;
            } catch (e) {
                return;
            }

            if (!doc || doc.tssgSheetSwipe) return;

            doc.tssgSheetSwipe = true;
            swipe.bindIframeTouch(frame);
        }

        var handle = {
            open:      open,
            close:     close,
            drop:      drop,
            isOpen:    isOpen,
            isDocked:  function () { return docked; },
            fill:      fill,
            title:     setTitle,
            bindFrame: bindFrame,
        };

        $sheet.data(DATA_KEY, handle);

        return handle;
    }

    // -- What a phone shows

    // A phone's keyboard takes the foot of the screen. Left alone it
    // covers the foot of the page: the layout keeps its height, the
    // browser pans what is in view, and a sheet at the layer's foot
    // runs under the keys. Two things keep a sheet's foot on the
    // keyboard (MAIL.md, decision 216).
    //
    // While a sheet is open the page's viewport tag asks the browser
    // to let the keyboard resize the layout
    // (interactive-widget=resizes-content), so the layer ends where
    // the keyboard begins and nothing has to be measured. The tag is
    // the page's own again once the last sheet closes.
    //
    // Where a browser does not resize (iOS), what is in view is
    // measured: how much of the layer is above it and under it is kept
    // in two properties sheet.css reads, and the panel stands between
    // them. While the page is zoomed the sheet stands as the layer
    // does.
    //
    // The measure is not always true. One phone's browser said what
    // was in view was a toolbar's height shorter than it was while the
    // keyboard was up, and a sheet pinned to that figure left a strip
    // of the page under Send and Schedule (decision 215, which this
    // replaces). So a small shortfall in a layer the keyboard has
    // plainly resized is not followed, and sheet.css paints the
    // sheet's own colour under the panel: a wrong figure shows more of
    // the sheet, never the page.
    var view = window.visualViewport || null;

    // A shortfall under this is a browser bar's worth, and a layer
    // this much shorter than it has stood was resized by a keyboard.
    var BAR_PX      = 100;
    var KEYBOARD_PX = 150;

    // A keyboard moves for a moment after the focus that called it,
    // and not every browser says when it has stopped.
    var SETTLE_MS = 350;

    var RESIZES = 'interactive-widget=resizes-content';

    var tag      = null;   // the page's viewport tag
    var tagWas   = null;   // its content while a sheet has added to it
    var wide     = 0;      // the window's width the layer was measured at
    var tallest  = 0;      // the tallest the layer has stood at that width
    var watching = false;  // a sheet is open on a phone
    var room     = '';     // the last measure, to tell a change by
    var settling = null;

    function resizes(on) {
        tag = tag || document.querySelector('meta[name="viewport"]');
        if (!tag) return;

        if (!on) {
            if (tagWas !== null) tag.setAttribute('content', tagWas);
            tagWas = null;
            return;
        }

        var content = tag.getAttribute('content') || '';

        if (tagWas !== null || content.indexOf('interactive-widget') !== -1) return;

        tagWas = content;
        tag.setAttribute('content', content ? content + ', ' + RESIZES : RESIZES);
    }

    // The layer's height and how much of it is out of view, above and
    // under.
    function measure(layer) {
        var height = layer.offsetHeight;
        var over   = Math.max(0, view.offsetTop);
        var under  = Math.max(0, height - over - view.height);

        if (window.innerWidth !== wide) {
            wide    = window.innerWidth;
            tallest = 0;
        }

        tallest = Math.max(tallest, height);

        if (under < BAR_PX && over < 1 && tallest - height >= KEYBOARD_PX) under = 0;

        return { height: height, over: Math.round(over), under: Math.round(under) };
    }

    // What the keyboard left in view may no longer hold the field
    // being typed in: the panel's own scroll padding says where it
    // stops.
    function keepInView($open) {
        var el = document.activeElement;

        if (!el || !$open.has(el).length) return;
        if (!$(el).is('input, textarea, select, [contenteditable="true"]')) return;

        el.scrollIntoView({ block: 'nearest' });
    }

    /**
     * Stand every open sheet in the room there is. `leaving` is a
     * sheet about to hide, which no longer counts as open.
     */
    function fit(leaving) {
        var $open = $(SHEET_SEL).filter(':visible').not(leaving || []);
        var found = null;

        watching = $open.length > 0 && !window.matchMedia(DESK_MQ).matches;
        resizes(watching);

        if (watching && view && Math.abs(view.scale - 1) <= 0.01) found = measure($open[0]);

        $(leaving || []).add(found ? [] : $open).each(function () {
            this.style.removeProperty('--tssg-sheet-over');
            this.style.removeProperty('--tssg-sheet-under');
        });

        if (!found) {
            room = '';
            return;
        }

        $open.each(function () {
            this.style.setProperty('--tssg-sheet-over', found.over + 'px');
            this.style.setProperty('--tssg-sheet-under', found.under + 'px');
        });

        var now = [found.height, found.over, found.under].join(' ');

        if (now === room) return;

        room = now;
        keepInView($open);
        $open.trigger('tssg:sheet:fit');
    }

    function refit() {
        if (watching) fit();
    }

    if (view) {
        view.addEventListener('resize', refit);
        view.addEventListener('scroll', refit);
    }

    $(window).on('resize.tssgSheet', refit);

    $(document).on('focusin.tssgSheet focusout.tssgSheet', SHEET_SEL, function () {
        window.clearTimeout(settling);
        settling = window.setTimeout(refit, SETTLE_MS);
    });

    // -- Every sheet

    $(document).on('click.tssgSheet', '[data-sheet-close]', function (e) {
        var handle = handleOf($(this).closest(SHEET_SEL));
        if (!handle) return;

        e.preventDefault();
        handle.close();
    });

    // A docked sheet at a desk is no overlay, so the stack's Escape
    // never finds it: the key closes it from inside, unless something
    // in it took the key, an overlay closed on it, or a modal is open
    // over the page.
    $(document).on('keydown.tssgSheet', SHEET_SEL, function (e) {
        if (e.key !== 'Escape' || e.isDefaultPrevented()) return;

        var handle = $(this).data(DATA_KEY);
        var stack  = window.TSSGOverlayStack;

        if (!handle || !handle.isDocked()) return;
        if (stack.depth() > 0 || stack.escapeHandled(e)) return;
        if ($('.tssg-modal-overlay:visible').length) return;

        stack.markEscapeHandled(e);
        handle.close();
    });

    $(document).on('tssg:sealed-frame:load', SHEET_SEL, function (e) {
        var handle = $(this).data(DATA_KEY);

        if (handle) handle.bindFrame(e.target);
    });

    // -- Public API

    function call(id, method, value) {
        var handle = handleOf(id);

        if (handle) handle[method](value);
    }

    window.TSSGSheet = {
        bind:   bind,
        open:   function (id, how) { call(id, 'open', how); },
        close:  function (id) { call(id, 'close'); },
        fill:   function (id, html) { call(id, 'fill', html); },
        title:  function (id, text) { call(id, 'title', text); },
        isOpen: function (id) {
            var handle = handleOf(id);

            return handle ? handle.isOpen() : false;
        },
    };

}(window, jQuery));
