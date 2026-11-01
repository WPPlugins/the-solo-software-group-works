// assets/js/admin/doc-preview.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Shared document preview modal.
 *
 * Used by proposals and invoices. Opens a fullscreen modal with
 * the rendered document. Configuration is read from data
 * attributes on the #tssg-preview-modal element:
 *
 *   data-ajax-action   AJAX action name (e.g. tssg_invoice_send)
 *   data-id-param      POST param key (e.g. invoice_id)
 *   data-model-id      Record ID to preview
 *   data-preview-btn   ID of the Preview button
 *   data-send-btn      ID of the panel Send button the modal's
 *                      "Looks Good, Send!" proxies to
 *
 * The AJAX response is the document fragment (the .invoice-doc or
 * .proposal-doc block). It is written into the iframe, and into the
 * print tab, inside a wrapper document that links the bundled fonts
 * and assets/css/public/document.css from the URLs in the localized
 * tssgDocPreview object.
 *
 * Renders iframe at 800px desktop width, CSS-scaled to fit. On
 * desktop the page is centered as a letter-proportioned sheet on a
 * surface; on narrow screens it fills the width for legibility.
 * Modal is moved to <body> on init so it escapes any ancestor
 * opacity/pointer-events restrictions. Browser back + swipe-to-
 * close are delegated to TSSGModalSwipe.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModalSwipe
 */

jQuery(function ($) {
    'use strict';

    var $modal       = $('#tssg-preview-modal');
    if (!$modal.length) return;

    var $body        = $('#tssg-preview-modal-body');
    var $placeholder = $('#tssg-preview-placeholder');
    var $closeBtn    = $('#tssg-preview-close');
    var $printBtn    = $('#tssg-preview-print');
    var $content     = $modal.find('.tssg-preview-modal-content');

    // Last successfully loaded document fragment, kept for printing.
    var lastHtml     = '';

    // Stylesheet URLs for the wrapper document (EditAssets localizes).
    var docConfig    = window.tssgDocPreview || {};

    var config = {
        ajaxAction: $modal.data('ajax-action'),
        idParam:    $modal.data('id-param'),
        modelId:    $modal.data('model-id'),
        previewBtn: $modal.data('preview-btn'),
        sendBtn:    $modal.data('send-btn'),
    };

    if (!config.ajaxAction || !config.modelId) return;

    var $previewBtn = $('#' + config.previewBtn);
    if (!$previewBtn.length) return;

    // Move to body so opacity/pointer-events containers can't trap it.
    $modal.appendTo('body');

    // Fixed document width for consistent rendering across viewports.
    var DOC_WIDTH = 800;

    // Side gutter around the centered page on desktop (surface shows).
    var GUTTER = 24;

    // US Letter aspect (11 / 8.5) - the minimum desktop page height so
    // a short document reads as a full sheet, not a squat rectangle.
    var LETTER_RATIO = 11 / 8.5;

    // Matches the edit.css preview breakpoint; keeps the JS gutter and
    // the CSS surface in lockstep.
    var DESKTOP_QUERY = '(min-width: 960px)';

    var swipe = TSSGModalSwipe.bind({
        modal:       $modal,
        scrollable:  $body,
        swipeTarget: $content,
        onOpen:      loadPreview,
    });

    $previewBtn.on('click', swipe.open);
    $closeBtn.on('click', swipe.close);
    $modal.on('click', '.tssg-preview-modal-overlay', function () { swipe.close(); });

    function loadPreview() {
        $placeholder.text('Loading preview...').show();
        $body.find('.tssg-preview-wrap').remove();

        var payload = { action_type: 'preview' };
        payload[config.idParam] = config.modelId;

        TSSGAjax.post(config.ajaxAction, payload, { silentFail: true })
            .done(function (data) {
                $placeholder.hide();
                lastHtml = data.html;
                renderInIframe(data.html);
            })
            .fail(function (res, textStatus) {
                $placeholder.text(textStatus === null || textStatus === 'error' || textStatus === 'timeout'
                    ? 'Network error. Try again.'
                    : (TSSGAjax.message(res, 'Preview failed.'))
                );
            });
    }

    function attr(value) {
        return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
    }

    // Wrap the fragment in a document of its own. A missing stylesheet
    // URL skips its link rather than emitting a broken one.
    function wrapDocument(fragment) {
        var links = '';

        if (docConfig.fontsCssUrl) {
            links += '<link rel="stylesheet" href="' + attr(docConfig.fontsCssUrl) + '">';
        }
        if (docConfig.documentCssUrl) {
            links += '<link rel="stylesheet" href="' + attr(docConfig.documentCssUrl) + '">';
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            + '<meta name="viewport" content="width=device-width, initial-scale=1">'
            + links
            + '</head><body class="tssg-document">' + fragment + '</body></html>';
    }

    // The wrapper goes in as srcdoc rather than through
    // document.write(): a frame written that way has no URL of its
    // own, and WordPress Playground's service worker answered its
    // stylesheet requests with 404, which showed the document unstyled
    // there. An srcdoc frame is served like the page itself, as the
    // stored-message preview (HtmlPreview) already is. The frame's
    // document exists once it has loaded, so the scaling, the swipe
    // binding and the font reflow wait for load.
    function renderInIframe(html) {
        var $wrap = $('<div class="tssg-preview-wrap"></div>');
        var $iframe = $(
            '<iframe class="tssg-preview-iframe" '
            + 'sandbox="allow-same-origin" frameborder="0"></iframe>'
        );

        $wrap.append($iframe);
        $body.append($wrap);

        $iframe.on('load', function () {
            var frame = $iframe[0];
            var doc   = frame.contentDocument;

            scaleToFit(frame, $wrap);
            swipe.bindIframeTouch(frame);

            // The linked fonts arrive after load and reflow the height.
            if (doc && doc.fonts && doc.fonts.ready) {
                doc.fonts.ready.then(function () {
                    scaleToFit(frame, $wrap);
                });
            }
        });

        $iframe[0].srcdoc = wrapDocument(html);
    }

    /**
     * Render the iframe at DOC_WIDTH then CSS-scale to fit. Desktop
     * keeps a side gutter and a letter-proportioned minimum height and
     * centers the page as a sheet; narrow screens fill the width with
     * the page's natural height for legibility.
     *
     * Runtime computed transform/width/height/margin are the
     * legitimate inline-style carve-out per the asset rules.
     */
    function scaleToFit(iframe, $wrap) {
        try {
            var iframeBody = iframe.contentDocument.body;
            if (!iframeBody) return;

            var desktop   = window.matchMedia(DESKTOP_QUERY).matches;
            var gutter    = desktop ? GUTTER : 0;
            var minHeight = desktop ? Math.round(DOC_WIDTH * LETTER_RATIO) : 0;

            var available = Math.max($body[0].clientWidth - gutter * 2, 1);
            var docHeight = Math.max(iframeBody.scrollHeight, minHeight, 300);

            iframe.style.width  = DOC_WIDTH + 'px';
            iframe.style.height = docHeight + 'px';

            var scale = Math.min(available / DOC_WIDTH, 1);

            iframe.style.transformOrigin = 'top left';
            iframe.style.transform       = 'scale(' + scale + ')';

            $wrap.css({
                width:    Math.ceil(DOC_WIDTH * scale) + 'px',
                height:   Math.ceil(docHeight * scale) + 'px',
                margin:   '0 auto',
                overflow: 'hidden',
            });
        } catch (e) {
            // Cross-origin iframe -- fall back to full width.
            iframe.style.width  = '100%';
            iframe.style.height = '600px';
        }
    }

    // -- "Looks Good, Send!"
    //
    // Delegated from the modal: a module may render this button into
    // a refresh region, in which case it is absent until a client is
    // attached and is replaced whenever the region reloads.

    $modal.on('click', '#tssg-preview-send', function () {
        swipe.close();

        if (!config.sendBtn) return;
        var $btn = $('#' + config.sendBtn);
        if ($btn.length) $btn.trigger('click');
    });

    // -- Print

    // Opens the rendered document as its own top-level page and prints
    // it. A new tab is the reliable cross-device route: mobile browsers
    // print the visible top document, so a hidden iframe ends up
    // printing the modal chrome instead of the document. No-op until a
    // preview has loaded, and inert on pages without a print button.
    $printBtn.on('click', function () {
        if (!lastHtml) return;
        if (!printDocument(lastHtml)) {
            window.alert('Allow pop-ups for this site to print the document.');
        }
    });

    function printDocument(html) {
        // The fragment goes into the same wrapper document as the
        // preview, followed by the print chrome. Injected here so the
        // shared document template stays free of print behavior (it
        // also feeds the public page). Adds a screen-only Close control
        // so the print tab can leave: window.close() closes a tab the
        // browser opened, and history.back() falls back to the editor
        // on same-tab browsers. The body selectors carry the wrapper's
        // class so they outrank document.css's body.tssg-document
        // padding. Printing waits for the linked fonts when the
        // browser can say so, then for the usual settle. No afterprint
        // hook: closing the tab from afterprint cancels the print job
        // on mobile.
        var injected =
            '<div id="tssg-print-bar">'
            + '<button type="button" id="tssg-print-close">Close</button>'
            + '</div>'
            + '<style>'
            + '#tssg-print-bar{position:fixed;top:0;left:0;right:0;z-index:2147483647;'
            + 'display:flex;justify-content:flex-end;padding:8px;background:#1B2D4F;}'
            + '#tssg-print-close{font:600 13px/1 -apple-system,Segoe UI,Roboto,sans-serif;'
            + 'color:#fff;background:transparent;border:1px solid rgba(255,255,255,0.5);'
            + 'border-radius:6px;padding:6px 14px;cursor:pointer;}'
            + 'body.tssg-document{padding-top:44px;}'
            + '@media print{#tssg-print-bar{display:none!important}'
            + 'body.tssg-document{padding-top:0!important}}'
            + '</style>'
            + '<script>'
            + 'function tssgPrintDone(){window.close();window.history.back();}'
            + 'var b=document.getElementById("tssg-print-close");'
            + 'if(b){b.addEventListener("click",tssgPrintDone);}'
            + 'window.addEventListener("load",function(){'
            + 'var ready=document.fonts&&document.fonts.ready?document.fonts.ready:Promise.resolve();'
            + 'ready.then(function(){setTimeout(function(){window.focus();window.print();},300);});'
            + '});'
            + '</script>';

        var doc = wrapDocument(html + injected);

        var url = URL.createObjectURL(new Blob([doc], { type: 'text/html' }));
        var win = window.open(url, '_blank');

        if (!win) {
            URL.revokeObjectURL(url);
            return false;
        }

        // Release the object URL once the new document has had time to
        // load and open its print dialog.
        setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
        return true;
    }
});
