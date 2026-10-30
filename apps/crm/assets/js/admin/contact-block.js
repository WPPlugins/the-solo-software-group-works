// assets/js/admin/contact-block.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Contact block interactions (commercial clients only):
 *   - Collapse / expand toggle
 *   - Primary star toggle (AJAX, moves to top)
 *   - Delete contact (AJAX + confirm modal)
 *   - Add new contact (AJAX + template cloning)
 *
 * All AJAX goes through the consolidated tssg_contact action
 * with action_type dispatch: add, delete, set_primary.
 *
 * Handler responses carry recipient_state, the client's
 * deliverability snapshot. It is rebroadcast on
 * tssg:client-recipient-state so client.js can sync the
 * send-notifier gating attributes without a reload.
 *
 * New contacts are injected by cloning the <template> rendered
 * in add-contact-button.blade.php, replacing __CONTACT_ID__ and
 * __BLOCK_ID__ placeholders with real values.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal
 */

jQuery(function ($) {
    'use strict';

    var $wrap = $('#contact-blocks-wrap');
    if (!$wrap.length) return;

    function broadcastRecipientState(data) {
        if (data && data.recipient_state) {
            $(document).trigger('tssg:client-recipient-state', [data.recipient_state]);
        }
    }

    // -- Collapse / expand

    $(document).on('click', '.contact-block__header', function (e) {
        if ($(e.target).closest('.contact-block__star, .contact-block__delete').length) return;

        var $header  = $(this);
        var targetId = $header.data('toggle');
        var $body    = $('#' + targetId);

        $body.toggleClass('is-collapsed');
        $header.find('.contact-block__chevron').toggleClass('is-open');
    });

    // -- Primary star

    $(document).on('click', '.contact-block__star', function (e) {
        e.stopPropagation();

        var $star = $(this);
        if ($star.hasClass('is-active')) return;

        var contactId = $star.data('contact-id');
        var clientId  = $('#model-id').val();

        TSSGAjax.post('tssg_contact', {
            action_type: 'set_primary',
            contact_id:  contactId,
            client_id:   clientId,
        }, { silentFail: true })
        .done(function (data) {
            // Clear all stars.
            $wrap.find('.contact-block__star')
                .removeClass('is-active')
                .find('.dashicons')
                .removeClass('dashicons-star-filled')
                .addClass('dashicons-star-empty');

            // Activate this one.
            $star.addClass('is-active')
                .find('.dashicons')
                .removeClass('dashicons-star-empty')
                .addClass('dashicons-star-filled');

            // Refresh labels and is-primary flags.
            var $block = $star.closest('.contact-block');

            $wrap.find('.contact-block').each(function () {
                var $b = $(this);
                if ($b.data('contact-id') === contactId) {
                    $b.find('.contact-block__label').text('Primary Contact');
                    $b.addClass('is-primary').attr('data-is-primary', '1');
                } else {
                    var first = $b.find('[data-contact-field="first_name"]').val() || '';
                    var last  = $b.find('[data-contact-field="last_name"]').val() || '';
                    var name  = $.trim(first + ' ' + last);
                    $b.find('.contact-block__label').text(name || 'Contact');
                    $b.removeClass('is-primary').attr('data-is-primary', '0');
                }
            });

            // Move new primary to top.
            $wrap.prepend($block.detach());

            broadcastRecipientState(data);
        });
    });

    // -- Delete contact

    $(document).on('click', '.contact-block__delete', function (e) {
        e.stopPropagation();

        var $btn      = $(this);
        var contactId = $btn.data('contact-id');
        var $block    = $btn.closest('.contact-block');
        var name      = $block.find('.contact-block__label').text();

        TSSGAjax.confirmThen({
            title:        'Remove Contact',
            message:      'Remove "' + name + '"? This cannot be undone.',
            confirmLabel: 'Remove',
            confirmClass: 'tssg-modal-btn-danger',
        }, function () { doDelete(contactId, $block); });
    });

    function doDelete(contactId, $block) {
        TSSGAjax.post('tssg_contact', {
            action_type: 'delete',
            contact_id:  contactId,
            client_id:   $('#model-id').val(),
        }, { silentFail: true })
        .done(function (data) {
            $block.slideUp(150, function () {
                $block.remove();

                if (!$wrap.find('.contact-block').length) {
                    $wrap.append(
                        '<p class="contact-blocks-empty" id="contacts-empty-msg">'
                        + 'No company contacts yet</p>'
                    );
                }
            });

            if (data && data.new_primary) {
                var $newPrimary = $wrap.find('[data-contact-id="' + data.new_primary + '"]');
                $newPrimary.find('.contact-block__star')
                    .addClass('is-active')
                    .find('.dashicons')
                    .removeClass('dashicons-star-empty')
                    .addClass('dashicons-star-filled');
                $newPrimary.find('.contact-block__label').text('Primary Contact');
                $newPrimary.addClass('is-primary');
            }

            broadcastRecipientState(data);
        });
    }

    // -- Add new contact

    $(document).on('click', '#add-contact-btn', function (e) {
        e.preventDefault();

        var $btn     = $(this);
        var clientId = $btn.data('client-id');

        $btn.addClass('tssg-action-pending');

        TSSGAjax.post('tssg_contact', {
            action_type: 'add',
            client_id:   clientId,
        }, {
            errorTitle:    'Add Failed',
            errorFallback: 'Failed to add contact.',
        })
        .done(function (data) {
            $('#contacts-empty-msg').remove();

            var $new = buildContactBlock(data.contact_id, data.is_primary);
            $new.addClass('contact-block--new');
            $wrap.append($new);

            if (window.TSSGInputFormat) {
                $new.find('[data-format]').each(function () {
                    TSSGInputFormat.init($(this));
                });
            }

            broadcastRecipientState(data);
        })
        .always(function () { $btn.removeClass('tssg-action-pending'); });
    });

    /**
     * Clone the server-rendered <template> and replace placeholders.
     * Mirrors the address block injection pattern.
     */
    function buildContactBlock(contactId, isPrimary) {
        var tmpl = document.getElementById('contact-block-template');
        if (!tmpl) return $();

        var blockId = 'contact-block-' + contactId;
        var html    = tmpl.innerHTML
            .replace(/__CONTACT_ID__/g, contactId)
            .replace(/__BLOCK_ID__/g, blockId);

        var $block = $(html);

        if (isPrimary) {
            $block.addClass('is-primary').attr('data-is-primary', '1');
            $block.find('.contact-block__star')
                .addClass('is-active')
                .find('.dashicons')
                .removeClass('dashicons-star-empty')
                .addClass('dashicons-star-filled');
            $block.find('.contact-block__label').text('Primary Contact');
        }

        return $block;
    }
});
