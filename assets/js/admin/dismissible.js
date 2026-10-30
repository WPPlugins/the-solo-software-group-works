// assets/js/admin/dismissible.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Generic dismissible UI hook, plus the flash-notice timer.
 *
 * Markup contract:
 *   <div data-dismissible-root data-dismissible-key="my_key">
 *     ...
 *     <button data-dismissible-action="dismiss">Got it</button>
 *   </div>
 *
 * On click of the dismiss action, posts the key to the shared
 * tssg_dismiss AJAX handler. On success, slides up and removes the
 * closest [data-dismissible-root] and fires a tssg:dismissed event
 * so consumers that want a different effect can listen.
 *
 * Server-side: DismissibleRegistry::register('my_key') once at init.
 * Unknown keys are rejected by the handler.
 *
 * Flash notices (.tssg-flash-notice) are a post-redirect result
 * readout, not a decision the admin has to make, so they fade
 * themselves out. Hovering or focusing inside cancels the timer
 * so a long result line stays readable.
 *
 * Requires: jQuery, TSSGAjax, TSSGListOps
 */

(function (window, $) {
    'use strict';

    var FLASH_SELECTOR = '.tssg-flash-notice';
    var FLASH_HOLD_MS  = 5000;
    var FLASH_FADE_MS  = 400;

    $(function () {
        $(FLASH_SELECTOR).each(function () {
            var $notice = $(this);
            var timer   = window.setTimeout(fade, FLASH_HOLD_MS);

            function fade() {
                $notice.addClass('is-fading');
                window.setTimeout(function () {
                    $notice.remove();
                }, FLASH_FADE_MS);
            }

            // Reading the result should not race the timer.
            $notice.on('mouseenter focusin', function () {
                window.clearTimeout(timer);
                $notice.removeClass('is-fading');
            });
        });
    });

    $(document).on('click', '[data-dismissible-action="dismiss"]', function (e) {
        e.preventDefault();

        const $root = $(this).closest('[data-dismissible-root]');
        if (!$root.length) return;

        const key = String($root.data('dismissible-key') || '').trim();
        if (!key) return;

        TSSGListOps.dismiss(key).done(function () {
            $root.trigger('tssg:dismissed', [key]);
            $root.slideUp(200, function () { $root.remove(); });
        });
    });

})(window, jQuery);
