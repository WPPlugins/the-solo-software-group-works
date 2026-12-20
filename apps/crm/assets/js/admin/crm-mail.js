// assets/js/admin/crm-mail.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Send Email on the CRM's records (x-tssg.record-send-email; MAIL.md,
 * Part 11, Send Email): the button in the Actions of a client, a
 * proposal, an invoice and a job, and the envelope beside a contact's
 * address. A press opens the email modal with the record named, so
 * the draft waits on the record and the reply is filed on it; the
 * envelope also starts To with the contact's own address.
 *
 * Requires: jQuery, TSSGMail (mail-compose.js, loaded on every page of
 * a person who may send, the only person the button is drawn for)
 */

(function ($) {
    'use strict';

    // -- Send Email

    // The Actions panels are drawn again by a view refresh, so the
    // press is heard on the document rather than on a panel.
    $(document).on('click', '[data-crm-mail-model]', function (e) {
        var $btn = $(this);
        var to   = [];

        e.preventDefault();

        if (!window.TSSGMail || typeof window.TSSGMail.compose !== 'function') return;

        try {
            to = JSON.parse($btn.attr('data-crm-mail-to') || '[]') || [];
        } catch (err) {
            to = [];
        }

        var options = {
            record: {
                model: $btn.attr('data-crm-mail-model'),
                id:    Number($btn.attr('data-crm-mail-id')) || 0,
            },
        };

        if (to.length) options.to = to;

        window.TSSGMail.compose(options);
    });

})(jQuery);
