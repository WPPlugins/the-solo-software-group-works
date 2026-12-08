// assets/js/admin/notifier-dropdown.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGNotifierDropdown - "Send Notifier" sidebar widget.
 *
 * init(opts):
 *   wrap          jQuery  outer dropdown wrap (carries data-client-name)
 *   btn           jQuery  toggle button
 *   dropdown      jQuery  panel that hides/shows
 *   search        jQuery  search input (optional)
 *   list          jQuery  container holding the option rows
 *   optionSel     CSS selector for options (default '.tssg-send-option')
 *   defaultHtml   button html restored after the flash state
 *   gate          fn($wrap, $options) - caller marks data-gated rows
 *                 to keep hidden and toggles its own hint elements
 *   buildPayload  fn($opt) -> object merged into the POST body
 *   confirmTitle  default 'Send Notifier'
 *   confirmMessage  string or fn($opt). String tokens: {title}, {client}
 *
 * Options each carry data-notifier-id, data-notifier-type, data-notifier-title.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, TSSGActivity (optional)
 */

(function (window, $) {
    'use strict';

    var DEFAULT_BTN_HTML =
        '<span class="dashicons dashicons-migrate"></span> Send Notifier';

    function init(opts) {
        opts = opts || {};
        var $wrap     = opts.wrap;
        var $btn      = opts.btn;
        var $dropdown = opts.dropdown;
        var $search   = opts.search;
        var $list     = opts.list;
        var optionSel = opts.optionSel || '.tssg-send-option';

        if (!$wrap || !$wrap.length || !$btn.length || !$dropdown.length) return;

        $btn.on('click', function (e) {
            e.stopPropagation();
            if (!$dropdown.prop('hidden')) { close(); return; }

            if (typeof opts.gate === 'function') {
                opts.gate($wrap, $list.find(optionSel));
            }
            if ($search && $search.length) $search.val('').trigger('input');

            $dropdown.prop('hidden', false);
            $btn.attr('aria-expanded', 'true');
            if ($search && $search.length) {
                setTimeout(function () { $search.focus(); }, 50);
            }
        });

        $(document).on('click', function (e) {
            if (!$wrap[0].contains(e.target)) close();
        });

        if ($search && $search.length) {
            $search.on('click', function (e) { e.stopPropagation(); });
            $search.on('input', function () {
                var term = String($(this).val() || '').trim().toLowerCase();
                $list.find(optionSel).each(function () {
                    var $opt = $(this);
                    if ($opt.data('gated')) { $opt.hide(); return; }
                    var title = ($opt.data('notifier-title') || '').toLowerCase();
                    $opt.toggle(!term || title.indexOf(term) !== -1);
                });
            });
        }

        $list.on('click', optionSel, function (e) {
            e.stopPropagation();
            var $opt         = $(this);
            var notifierId   = $opt.data('notifier-id');
            var notifierType = $opt.data('notifier-type');
            var notifierName = $opt.data('notifier-title');
            var clientName   = $wrap.data('client-name') || 'this client';

            close();

            var msg = typeof opts.confirmMessage === 'function'
                ? opts.confirmMessage($opt)
                : (opts.confirmMessage || 'Send "{title}" to {client}?')
                    .replace('{title}', notifierName)
                    .replace('{client}', clientName);

            window.TSSGAjax.confirmThen({
                title:        opts.confirmTitle || 'Send Notifier',
                message:      msg,
                confirmLabel: 'Send',
                confirmClass: 'tssg-modal-btn-primary',
            }, function () { doSend(notifierId, notifierType, $opt); });
        });

        function close() {
            $dropdown.prop('hidden', true);
            $btn.attr('aria-expanded', 'false');
        }

        function doSend(notifierId, notifierType, $opt) {
            window.TSSGAjax.busyLabel($btn, 'Sending...').prop('disabled', true);

            var extra = (typeof opts.buildPayload === 'function')
                ? (opts.buildPayload($opt) || {})
                : {};
            var payload = $.extend({
                notifier_id:   notifierId,
                notifier_type: notifierType,
            }, extra);

            window.TSSGAjax.post('tssg_send_notifier', payload, { silentFail: true })
                .done(function () {
                    $btn.html('<span class="dashicons dashicons-yes-alt"></span> Sent!')
                        .addClass('is-success');
                    if (window.TSSGActivity) TSSGActivity.refresh();
                })
                .fail(function (res) {
                    var label = window.TSSGAjax.message(res, 'Send failed');
                    if (window.TSSGModal && window.TSSGModal.alert) {
                        TSSGModal.alert({ title: 'Send Failed', message: label });
                    }
                    $btn.html('<span class="dashicons dashicons-warning"></span> Failed')
                        .addClass('is-error');
                })
                .always(function () {
                    setTimeout(function () {
                        $btn.html(opts.defaultHtml || DEFAULT_BTN_HTML)
                            .removeClass('is-success is-error')
                            .prop('disabled', false);
                    }, 2500);
                });
        }
    }

    window.TSSGNotifierDropdown = { init: init };

}(window, jQuery));
