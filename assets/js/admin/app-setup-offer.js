// assets/js/admin/app-setup-offer.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Not now on the dashboard card that offers an app's setup
 * (x-tssg.app-setup-offer). The answer is stored for the whole
 * site, and the handler names the page to land on, since the
 * person may have been moved to another app.
 *
 * Requires: jQuery, TSSGAjax
 */

(function (window, $) {
    'use strict';

    $(document).on('click', '[data-app-setup-decline]', function () {
        var $button = $(this);
        var slug    = String($button.closest('[data-app-setup-offer]').data('app-setup-offer') || '');

        if (slug === '') return;

        window.TSSGAjax.withBusy($button, 'Not now', function () {
            return window.TSSGAjax.post('tssg_app_setup_decline', { app: slug })
                .done(function (data) {
                    if (data && data.redirect) {
                        window.location = data.redirect;
                    }
                });
        });
    });

}(window, jQuery));
