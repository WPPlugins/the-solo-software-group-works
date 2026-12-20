// assets/js/admin/correspondence.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Conversation panel (x-tssg.correspondence; MAIL.md, Part 11,
 * and decisions 211 and 212) on a record's page.
 *
 * Handles:
 *   - See all in the free edition, which has no Mail page to lead
 *     to: the conversations past the panel's limit are drawn hidden,
 *     and one press shows them, with no second request
 *   - Send Email at the panel's head: the email modal opened with the
 *     record named (TSSGMail.compose), so the email is filed on it
 *   - the redraw once an email leaves (tssg:mail:sent) or a send does
 *     (tssg:send:done, the send flow's), so the panel says what was
 *     just sent; the answer is the whole panel, or '' where the
 *     person may no longer see it (CorrespondenceHandler)
 *
 * Requires: jQuery, TSSGAjax; TSSGMail where the email modal is drawn
 */

(function ($) {
    'use strict';

    var PANEL = '[data-correspondence]';

    // -- See all, in place

    $(document).on('click', '[data-correspondence-show]', function () {
        var $panel = $(this).closest(PANEL);

        $panel.find('[data-correspondence-more]').prop('hidden', false).removeAttr('data-correspondence-more');
        $(this).closest('p').remove();
    });

    // -- Send Email

    $(document).on('click', '[data-correspondence-send]', function () {
        if (!window.TSSGMail || typeof window.TSSGMail.compose !== 'function') return;

        window.TSSGMail.compose({
            record: { model: String($(this).data('model') || ''), id: Number($(this).data('id')) || 0 },
        });
    });

    // -- Redraw after a send

    // One request a panel at a time; an answer older than the latest
    // asked for is dropped, as activity-refresh.js drops one.
    var asked = 0;

    function redraw($panel) {
        var mine = ++asked;

        $panel.find('.tssg-correspondence').attr('aria-busy', 'true');

        TSSGAjax.post('tssg_correspondence', {
            model_class: $panel.data('model-class'),
            model_id:    $panel.data('model-id'),
            limit:       $panel.data('limit'),
            send:        String($panel.data('send')) === '0' ? 0 : 1,
        }, { silentFail: true }).done(function (data) {
            if (mine !== asked) return;

            $panel.replaceWith((data && data.html) || '');
        }).always(function () {
            $panel.find('.tssg-correspondence').removeAttr('aria-busy');
        });
    }

    $(document).on('tssg:mail:sent tssg:send:done', function () {
        $(PANEL).each(function () {
            redraw($(this));
        });
    });

})(jQuery);
