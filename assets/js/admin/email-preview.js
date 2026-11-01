// assets/js/admin/email-preview.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Email body editor tab switching.
 *
 * Toggles between Raw HTML (textarea) and Preview (rendered HTML
 * in an iframe). The preview renders the current textarea
 * content in a sandboxed iframe so admin page CSS doesn't bleed
 * into the preview.
 *
 * The frame document links the plugin's email-document stylesheet
 * by URL (window.tssgEmailPreview.cssUrl, localized by
 * SharedAssets), the same file HtmlPreview prints for stored
 * bodies, so this file carries no CSS of its own.
 *
 * Panes use the [hidden] attribute (no inline display style).
 * The tab handler toggles hidden via prop() so the JS swap and
 * the initial server-rendered state agree.
 *
 * Requires: jQuery
 */

(function (window, $) {
    'use strict';

    var IFRAME_MIN_HEIGHT = 120;
    var IFRAME_MAX_HEIGHT = 500;

    $(document).on('click', '.tssg-editor-tab', function (e) {
        e.preventDefault();

        var $tab  = $(this);
        var tab   = $tab.data('tab');
        var $wrap = $tab.closest('.tssg-message-editor-wrap');

        $wrap.find('.tssg-editor-tab').removeClass('is-active');
        $tab.addClass('is-active');

        $wrap.find('.tssg-editor-pane')
            .prop('hidden', true)
            .removeClass('is-active');

        $wrap.find('[data-pane="' + tab + '"]')
            .prop('hidden', false)
            .addClass('is-active');

        if (tab === 'preview') renderPreview($wrap);
    });

    function renderPreview($wrap) {
        var $textarea = $wrap.find('[data-field="body_html"]');
        var $preview  = $wrap.find('.tssg-email-preview');
        var html      = ($textarea.val() || '').trim();

        if (!html) {
            $preview.html('<p class="tssg-preview-empty">No content to preview yet.</p>');
            return;
        }

        var $iframe = $(
            '<iframe class="tssg-preview-iframe" '
            + 'sandbox="allow-same-origin" frameborder="0"></iframe>'
        );

        $preview.empty().append($iframe);

        // srcdoc rather than document.write(), as doc-preview.js and
        // HtmlPreview do: a written frame has no URL of its own, and
        // WordPress Playground's service worker refused its stylesheet
        // request, which showed the preview unstyled there.
        $iframe.on('load', function () { autoResize(this); });
        $iframe[0].srcdoc = wrapInDocument(html);
    }

    /**
     * Wrap raw HTML in a minimal document that links the
     * email-document stylesheet. Falls back to no stylesheet if
     * the URL is missing so the preview still renders something.
     */
    function wrapInDocument(html) {
        var cfg  = window.tssgEmailPreview || {};
        var link = typeof cfg.cssUrl === 'string' && cfg.cssUrl !== ''
            ? '<link rel="stylesheet" href="' + escapeAttribute(cfg.cssUrl) + '">'
            : '';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8">'
            + link
            + '</head><body>' + html + '</body></html>';
    }

    function escapeAttribute(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;');
    }

    function autoResize(iframe) {
        try {
            var body = iframe.contentDocument && iframe.contentDocument.body;
            if (!body) return;
            var h = Math.min(Math.max(body.scrollHeight + 32, IFRAME_MIN_HEIGHT), IFRAME_MAX_HEIGHT);
            iframe.style.height = h + 'px';
        } catch (e) {
            iframe.style.height = '300px';
        }
    }

})(window, jQuery);
