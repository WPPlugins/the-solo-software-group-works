// assets/js/admin/mailboxes.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The mailboxes on Settings > Mail (MAIL.md, Part 20): the default on
 * top, the others listed under the sender's fields. Their two actions
 * are requests to MailboxHandler: Make default (tssg_mailbox_automatic)
 * and Disconnect (tssg_mailbox_disconnect), which asks first, since
 * Works forgets the mailbox's password, and mail goes back to the
 * website's own mailer where the mailbox was the default.
 *
 * Each answers the top and the list as they stand, drawn by the server
 * from the partials the page drew them from, and both are put back
 * whole, so which mailbox is the default and what each offers are
 * never worked out here. The From address follows the same answer:
 * the Backup From address under the Reply-To while a mailbox is the
 * default, the From address over it while none is. So does the line
 * under the hourly limit. A mailbox is connected in Mail setup, which
 * both lead to.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, TSSGToast. Nonces come from
 * the global tssgNonces map.
 */

(function (window, $) {
    'use strict';

    // The tab around the two parts this redraws, which stays put.
    var $tab = $('#tssg-mail-default').parent();
    if (!$tab.length) return;

    var Ajax    = window.TSSGAjax;
    var $sender = $('#tssg-mail-sender');

    /**
     * The From address is the sender while no mailbox is the default,
     * over the Reply-To, and the backup under it while one is. The
     * words for each are the section's own (data-from-*).
     */
    function placeFrom(backup) {
        var $row   = $('#email_from_address').closest('tr');
        var $reply = $('#email_reply_to').closest('tr');
        var words  = $sender.data();

        if (backup) {
            $row.insertAfter($reply);
        } else {
            $row.insertBefore($reply);
        }

        $row.find('label[for="email_from_address"]').text(backup ? words.fromLabelBackup : words.fromLabel);
        $row.find('.description').first().text(backup ? words.fromHintBackup : words.fromHint);
    }

    function redraw(data) {
        var automatic = String(data.automatic || '');
        var capNote   = String(data.cap_note || '');

        $('#tssg-mail-default').replaceWith(data.top);
        $('#tssg-mail-mailboxes').replaceWith(data.others);
        placeFrom(automatic !== '');

        $('[data-mail-cap-note]').text(capNote).prop('hidden', capNote === '');

        if (window.TSSGToast && data.message) {
            window.TSSGToast.show({ message: data.message });
        }
    }

    // The default's section, or a row of the list.
    function mailboxOf(control) {
        return $(control).closest('[data-mailbox]');
    }

    $tab.on('click', '[data-mailbox-automatic]', function () {
        var $button = $(this);

        Ajax.withBusy($button, 'Saving...', function () {
            return Ajax.post('tssg_mailbox_automatic', { id: mailboxOf($button).data('mailbox') }).done(redraw);
        });
    });

    // Only the default's question says where the emails go next: the
    // others leave the default as it was.
    $tab.on('click', '[data-mailbox-disconnect]', function () {
        var $mailbox = mailboxOf(this);
        var address  = String($mailbox.data('address') || 'this mailbox');
        var after    = $mailbox.is('[data-mail-default]')
            ? ' Emails go by this website\'s own mailer until another mailbox is the default.'
            : '';

        Ajax.confirmPost(
            {
                title:        'Disconnect ' + address + '?',
                message:      'Works forgets its password and stops sending through it. Nothing changes at your host: the mailbox and its mail stay where they are.' + after,
                confirmLabel: 'Disconnect',
                confirmClass: 'tssg-modal-btn-warning'
            },
            'tssg_mailbox_disconnect',
            { id: $mailbox.data('mailbox') }
        ).done(redraw);
    });

}(window, jQuery));
