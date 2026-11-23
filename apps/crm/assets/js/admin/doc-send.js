// assets/js/admin/doc-send.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Document send/resend and public-link copy for sidebar send panels.
 *
 * Configuration is read from data attributes on the sidebar panel
 * (.tssg-sidebar-panel[data-ajax-action]):
 *   data-ajax-action      AJAX action name (e.g. tssg_invoice_send)
 *   data-id-param         POST param key (e.g. invoice_id)
 *   data-model-id         Record id to send
 *   data-module-label     Human label for the modal (e.g. "Invoice")
 *   data-recipient-name   Resolved recipient name for the confirm
 *   data-recipient-email  Resolved recipient email for the confirm
 *   data-refresh-action   Optional region-refresh action. When set,
 *                         a send re-renders its regions from the
 *                         server instead of patching the page here.
 *
 * A module whose send button lives in a refreshed region repeats
 * the recipient on the button, because the panel's own attributes
 * are fixed at page load while the button is re-rendered.
 *
 * Expected children:
 *   .tssg-doc-send-btn       Send / Resend button
 *   .tssg-doc-mark-sent-btn  Mark as Sent, on an invoice or a
 *                            proposal not yet sent
 *   .tssg-send-feedback      Feedback wrap
 *   .tssg-public-link-wrap   Pre-rendered, hidden until first send;
 *                            JS sets href/data-url and unhides.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal, TSSGActivity
 *           (optional), TSSGViewRefresh (optional)
 */

jQuery(function ($) {
    'use strict';

    var $panel = $('.tssg-sidebar-panel[data-ajax-action]');
    if (!$panel.length) return;

    var config = {
        ajaxAction:     $panel.data('ajax-action'),
        idParam:        $panel.data('id-param'),
        modelId:        $panel.data('model-id'),
        moduleLabel:    $panel.data('module-label') || 'Document',
        refreshAction:  $panel.data('refresh-action') || '',
        recipientName:  $panel.data('recipient-name') || '',
        recipientEmail: $panel.data('recipient-email') || '',
    };
    if (!config.ajaxAction || !config.modelId) return;

    /**
     * Recipient for the confirm copy. The button wins when it
     * carries its own pair, since a re-rendered button holds the
     * current client while the panel still holds the load-time one.
     *
     * @param  {jQuery} $btn
     * @returns {{name: string, email: string}}
     */
    function recipientFor($btn) {
        var email = $btn.attr('data-recipient-email');

        return (email === undefined)
            ? { name: config.recipientName, email: config.recipientEmail }
            : { name: $btn.attr('data-recipient-name') || '', email: email };
    }

    // -- Send / Resend

    $panel.on('click', '.tssg-doc-send-btn', function () {
        var $btn      = $(this);
        var isResend  = $btn.find('.dashicons').hasClass('dashicons-controls-repeat');
        var label     = isResend ? 'Resend' : 'Send';
        var recipient = recipientFor($btn);

        // "Send this invoice to Jane Smith (jane@example.com)?" when
        // the recipient resolves, generic copy otherwise.
        var target = recipient.email
            ? (recipient.name
                ? recipient.name + ' (' + recipient.email + ')'
                : recipient.email)
            : 'the linked client';

        TSSGAjax.confirmThen({
            title:        label + ' ' + config.moduleLabel,
            message:      label + ' this ' + config.moduleLabel.toLowerCase()
                          + ' to ' + target + '?',
            confirmLabel: label,
            confirmClass: 'tssg-modal-btn-primary',
        }, function () { doSend($btn); });
    });

    // -- Mark as Sent
    //
    // A document the client already has is marked sent with no
    // email: an invoice issued as it is dated, a proposal put before
    // the client. The confirm's sentence is the server's, asked for
    // as the button is pressed and once the page's saves are in, so
    // it names the dates as they are stored and whether a reminder
    // would follow. A service plan's mark is interrupted as its send
    // is, with the provisioning question, and re-posts with the
    // answer. The page reloads on the answer: the panel, the header
    // and the lock all change with the status.

    $panel.on('click', '.tssg-doc-mark-sent-btn', function () {
        var $btn = $(this);
        if ($btn.prop('disabled')) return;

        var payload = {};
        payload[config.idParam] = config.modelId;

        function refused(res, textStatus, fallback) {
            $btn.prop('disabled', false);
            showFeedback(
                textStatus === 'error' ? TSSGAjax.message(res, fallback) : 'Network error. Try again.',
                'error'
            );
        }

        function mark(extra) {
            $btn.prop('disabled', true);
            showFeedback('Marking as sent...', 'info');

            TSSGAjax.post(config.ajaxAction, $.extend({ action_type: 'mark_sent' }, payload, extra || {}), { silentFail: true })
                .done(function (d) {
                    if (d.needs_provision_confirm) {
                        $btn.prop('disabled', false);
                        $(document).trigger('tssg:provision-confirm', [
                            d.preview,
                            function (fields) {
                                mark($.extend({ provision_confirmed: 1 }, fields || {}));
                            },
                        ]);
                        return;
                    }

                    showFeedback(d.message || 'Marked as sent.', 'success');
                    setTimeout(TSSGDom.reloadPage, 900);
                })
                .fail(function (res, textStatus) { refused(res, textStatus, 'Could not mark as sent.'); });
        }

        function ask() {
            TSSGAjax.post(config.ajaxAction, $.extend({ action_type: 'mark_sent_ask' }, payload), { silentFail: true })
                .done(function (d) {
                    $btn.prop('disabled', false);

                    TSSGAjax.confirmThen({
                        title:        'Mark as Sent',
                        message:      d.ask,
                        confirmLabel: 'Mark as Sent',
                        confirmClass: 'tssg-modal-btn-primary',
                    }, function () { mark(); });
                })
                .fail(function (res, textStatus) { refused(res, textStatus, 'Could not mark as sent.'); });
        }

        $btn.prop('disabled', true);

        if (window.TSSGSave && typeof window.TSSGSave.whenIdle === 'function') {
            window.TSSGSave.whenIdle().always(ask);
        } else {
            ask();
        }
    });

    function doSend($btn, extra) {
        $btn.prop('disabled', true);
        showFeedback('Sending...', 'info');

        var payload = { action_type: 'send' };
        payload[config.idParam] = config.modelId;
        if (extra) $.extend(payload, extra);

        TSSGAjax.post(config.ajaxAction, payload, { silentFail: true })
            .done(function (d) {
                // A send can be interrupted with a confirmation the
                // server needs answered (a service plan's provisioning
                // preview). Hand the payload to the listener along
                // with a retry that re-posts with the answer.
                if (d.needs_provision_confirm) {
                    $btn.prop('disabled', false);
                    $(document).trigger('tssg:provision-confirm', [
                        d.preview,
                        function (fields) {
                            doSend($btn, $.extend(
                                { provision_confirmed: 1 }, fields || {}
                            ));
                        },
                    ]);
                    return;
                }

                showFeedback(d.message || 'Sent.', 'success');

                // Reveal pre-rendered public link wrap and populate it
                if (d.url) revealPublicLink($panel, d.url);

                if (config.refreshAction && window.TSSGViewRefresh) {
                    // The server re-renders the status badge, the sent
                    // date, and the Send-to-Resend swap together.
                    var refreshPayload = {};
                    refreshPayload[config.idParam] = config.modelId;
                    TSSGViewRefresh.refresh(
                        config.refreshAction, refreshPayload, { silentFail: true }
                    );
                } else if (!d.status || d.status === 'sent') {
                    applySentState($btn, d);
                } else {
                    // The send left a status the patch can't draw: an
                    // invoice its deposits settle reads Paid, and a
                    // resent Viewed or Partial invoice keeps its own.
                    setTimeout(TSSGDom.reloadPage, 1200);
                }

                if (window.TSSGActivity) TSSGActivity.refresh();
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Send failed.')
                    : 'Network error. Try again.';
                showFeedback(msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    }

    /**
     * Patch the page for modules without a region refresh: this
     * record's status badge, its sent date, and the button label.
     * Scoped to #tssg-info-status so badges belonging to other
     * records in the sidebar are left alone.
     */
    function applySentState($btn, d) {
        $('#tssg-info-status')
            .attr('class', 'tssg-badge tssg-badge-status-sent')
            .text('Sent');

        if (d.sent_at) {
            var $sentValue = $('.tssg-info-label').filter(function () {
                return $(this).text().trim() === 'Sent';
            }).siblings('.tssg-info-value');
            if ($sentValue.length) {
                $sentValue.text(TSSGDom.formatDateShort(d.sent_at));
            }
        }

        $btn.find('.dashicons')
            .removeClass('dashicons-email-alt')
            .addClass('dashicons-controls-repeat');
        $btn.contents().last().replaceWith(' Resend');
    }

    function revealPublicLink($panel, url) {
        var $wrap = $panel.find('.tssg-public-link-wrap');
        if (!$wrap.length) return;

        var $link = $wrap.find('.tssg-public-link');
        $link.attr('href', url).text(url);

        $wrap.find('.tssg-copy-link-btn').attr('data-url', url);
        $wrap.prop('hidden', false);
    }

    // -- Copy link

    $panel.on('click', '.tssg-copy-link-btn', function () {
        var $btn = $(this);
        var url  = $btn.data('url');
        if (!url) return;

        TSSGDom.copyToClipboard(url).then(function (ok) {
            var $icon = $btn.find('.dashicons');
            $icon.removeClass('dashicons-admin-page')
                 .addClass(ok ? 'dashicons-yes' : 'dashicons-warning');
            setTimeout(function () {
                $icon.removeClass('dashicons-yes dashicons-warning')
                     .addClass('dashicons-admin-page');
            }, 1500);
        });
    });

    function showFeedback(msg, type) {
        TSSGDom.flashFeedback($panel.find('.tssg-send-feedback'), msg, type);
    }
});
