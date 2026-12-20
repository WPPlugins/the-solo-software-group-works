// assets/js/admin/sealed-frame.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGSealedFrame - what the page does around a sealed frame
 * (x-tssg.sealed-frame, SealedFrame.php): fitting it to what it
 * holds, and drawing it again under another policy.
 *
 * Nothing runs inside a sealed frame, so everything here is done
 * from the page, and only for a frame whose policy lets the page
 * reach its document (mail, mail-pictures). A frame under the
 * policy for Works' own markup has an origin of its own: it cannot
 * be reached, keeps the fixed height its stylesheet gives it, and
 * is left alone.
 *
 * Handles:
 *   - fit ([data-fit]): the frame is as tall as its document, so an
 *     email scrolls with the page and never inside itself. A
 *     document wider than the frame is drawn smaller to fit, as a
 *     phone's mail app draws it, down to MIN_ZOOM; past that the
 *     frame scrolls sideways. Fitted again when the frame's width
 *     changes (a turned phone, a sheet that opens) and grown when a
 *     picture inside it loads.
 *   - links: every link in the document opens a new tab and hands
 *     the page it opens neither this window nor its address,
 *     whatever target the email gave it.
 *   - redraw: a new document, for Show pictures.
 *
 * Events, triggered on the frame (they bubble):
 *   tssg:sealed-frame:load  its document is drawn, fitted where it
 *                           fits
 *
 * Public API (window.TSSGSealedFrame):
 *   fit(root)                    fit the frames in root now (a
 *                                frame, an element or a selector)
 *   redraw(frame, html, policy)  draw the document
 *                                SealedFrame::document() answered,
 *                                under the policy it was built for.
 *                                Returns false, and draws nothing,
 *                                for a mail policy's document that
 *                                does not open with its content
 *                                policy.
 *
 * Requires: jQuery
 */

(function (window, $) {
    'use strict';

    var FRAME_SEL = 'iframe[data-sealed-frame]';

    // The sandbox of each policy. SealedFrame.php is where the
    // tokens are decided and explained; redraw() only repeats them.
    var MAIL_SANDBOX = 'allow-same-origin allow-popups allow-popups-to-escape-sandbox';
    var SANDBOX      = {
        'own':           '',
        'mail':          MAIL_SANDBOX,
        'mail-pictures': MAIL_SANDBOX,
    };

    // How a mail policy's document opens, as SealedFrame::document()
    // writes it: its charset, then the content policy that loads
    // nothing from outside. redraw() draws no other, so a fragment
    // handed to it by mistake is refused and never drawn unguarded.
    var MAIL_OPENING = '<!DOCTYPE html><html><head><meta charset="utf-8">'
        + '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; ';

    // The smallest a document too wide for its frame is drawn, and
    // the room a sideways scrollbar takes at the frame's foot.
    var MIN_ZOOM     = 0.5;
    var SCROLLBAR_PX = 16;

    // -- Reaching in

    // The frame's document, or null for one the page may not reach
    // or that is not drawn yet.
    function reach(frame) {
        var doc = null;

        try {
            doc = frame.contentDocument;
        } catch (e) {
            return null;
        }

        return doc && doc.body && doc.URL === 'about:srcdoc' ? doc : null;
    }

    // -- Fit

    function fit(frame) {
        var doc = reach(frame);

        if (!doc || !frame.hasAttribute('data-fit') || !frame.clientWidth) return;

        var root = doc.documentElement;
        var body = doc.body;

        // Measured with no height of its own, so the document's
        // height is its content's and not the frame's; and with no
        // scrollbar down the side taking width from the content.
        root.style.overflowY = 'hidden';
        body.style.zoom      = '';
        frame.style.height   = '0px';

        var room = root.clientWidth;
        var wide = root.scrollWidth;
        var zoom = room > 0 && wide > room + 1 ? Math.max(MIN_ZOOM, room / wide) : 1;

        if (zoom < 1) body.style.zoom = String(zoom);

        var height = root.scrollHeight;

        if (root.scrollWidth > root.clientWidth + 1) height += SCROLLBAR_PX;

        frame.style.height = height + 'px';
        frame.tssgFitWidth = frame.clientWidth;
    }

    // A picture that loads after the fit makes the document taller.
    // Read without taking the frame's height away, which would pull
    // the page's scroll about: the document is never shorter than
    // its frame, so this only ever grows.
    function grow(frame) {
        var doc = reach(frame);

        if (!doc || !frame.hasAttribute('data-fit') || !frame.clientWidth) return;

        var height = doc.documentElement.scrollHeight;

        if (height > frame.clientHeight) frame.style.height = height + 'px';
    }

    // A frame whose width changed is fitted again: hidden frames
    // have none, so this is also what fits one as it is first shown.
    var widths = window.ResizeObserver
        ? new window.ResizeObserver(function (entries) {
            entries.forEach(function (entry) {
                var frame = entry.target;

                if (frame.clientWidth && frame.clientWidth !== frame.tssgFitWidth) fit(frame);
            });
        })
        : null;

    // -- A document drawn

    function drawn(frame) {
        var doc = reach(frame);

        if (!doc || doc.tssgSealed) return;

        doc.tssgSealed = true;

        // Whatever target an email gave a link, it leaves in a new
        // tab, and the page it opens gets no handle on this one.
        $(doc).find('a[href], area[href]').attr({ target: '_blank', rel: 'noopener noreferrer' });

        fit(frame);

        doc.addEventListener('load', function () { grow(frame); }, true);
        if (widths) widths.observe(frame);

        $(frame).trigger('tssg:sealed-frame:load');
    }

    // A frame's load does not bubble, so it is caught on the way
    // down, for a frame put on the page at any time.
    document.addEventListener('load', function (e) {
        if (e.target && e.target.matches && e.target.matches(FRAME_SEL)) drawn(e.target);
    }, true);

    // Frames whose document was drawn before this script ran.
    $(function () {
        $(FRAME_SEL).each(function () { drawn(this); });
    });

    // -- Public API

    function framesIn(root) {
        var $root = $(root);

        return $root.filter(FRAME_SEL).add($root.find(FRAME_SEL));
    }

    function fitAll(root) {
        framesIn(root || document).each(function () { fit(this); });
    }

    function carriesPolicy(html) {
        return String(html).indexOf(MAIL_OPENING) === 0;
    }

    function redraw(frame, html, policy) {
        var el = framesIn(frame)[0];

        if (!el) return false;

        if (!Object.prototype.hasOwnProperty.call(SANDBOX, policy)) policy = 'mail';
        if (policy !== 'own' && !carriesPolicy(html)) return false;

        // The sandbox a frame is drawn under is read as its document
        // loads, so it is set before the document.
        el.setAttribute('sandbox', SANDBOX[policy]);
        el.setAttribute('data-policy', policy);
        el.srcdoc = String(html);

        return true;
    }

    window.TSSGSealedFrame = { fit: fitAll, redraw: redraw };

}(window, jQuery));
