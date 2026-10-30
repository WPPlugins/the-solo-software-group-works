// assets/js/admin/copy-button.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Generic copy-to-clipboard binding for any button with a
 * data-copy-target attribute referencing an input id.
 *
 * Markup contract:
 *   <input id="some-id" value="...">
 *   <button class="tssg-copy-btn" data-copy-target="some-id">Copy</button>
 *
 * Currently used by:
 *   - Twilio inbound webhook URL panel on Settings > Integrations
 *   - the calendar feed link on My Profile
 *
 * Requires: jQuery, TSSGDom
 */

jQuery(function ($) {
    'use strict';

    $(document).on('click', '.tssg-copy-btn', function (e) {
        e.preventDefault();

        var $btn   = $(this);
        var target = $btn.data('copy-target');
        var $src   = target ? $('#' + target) : $();
        if (!$src.length) return;

        var value = $src.val();
        if (typeof value !== 'string' || value === '') return;

        TSSGDom.copyToClipboard(value).then(function (ok) {
            flash($btn, ok ? 'Copied' : 'Copy failed');
        });
    });

    function flash($btn, message) {
        var original = $btn.data('original-label') || $btn.text();
        $btn.data('original-label', original).text(message);
        setTimeout(function () { $btn.text(original); }, 1500);
    }
});
