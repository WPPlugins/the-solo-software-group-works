// assets/js/admin/secret-input.js
// Copyright (c) 2026 The Solo Software Group

/**
 * A secret's field (x-tssg.secret-input): a saved key is drawn as
 * "Saved, ends in 1234" with Replace, never as a filled field.
 *
 * Handles:
 *   Replace  opens the empty field, focused, with Cancel beside it
 *   Cancel   closes it, and the saved key stays as it was. The typed
 *            text goes as the press begins, before the field's blur,
 *            so the save that blur would make has nothing to send;
 *            Escape in the field does the same
 *   Show     keeps the focus in the field under a pointer, so a look
 *            at what was typed is not taken for leaving the field
 *   A save   an autosaved field that saves is drawn as the saved line
 *            again, with the last four the answer gives
 *            (SettingsSaveHandler); what was typed is not kept
 *   Remove   asks first, in the field's own words, and on the answer
 *            Remove posts the setting's save with its explicit remove
 *            flag, never an empty value; the field is the plain empty
 *            one again and the page hears tssg:field-saved, as after
 *            any save, so a status pill checks again
 *
 * window.TSSGSecret, for a page that posts its own key (the license
 * panel, a bank connection) and a script that asks whether a key is
 * in place (the Twilio status pill, the SMS attestation):
 *   has($input)               a key is saved, or typed in the field
 *   saved($input, ends)       draw the saved line with these four
 *   cleared($input)           draw the field with no key behind it
 *   replaceable($input, yes)  offer Replace or not
 *
 * Requires: jQuery, TSSGAjax (Remove)
 */

(function (window, $) {
    'use strict';

    function blockOf($input) {
        return $input.closest('.tssg-secret');
    }

    function inputOf($block) {
        return $block.find('.tssg-secret-entry input').first();
    }

    // The field emptied with its baseline, so save-core finds nothing
    // to send when it is left, and put back to dots if Show had it.
    function empty($input) {
        $input.val('').data('original-value', '').attr('type', 'password');

        blockOf($input).find('.tssg-reveal-toggle')
            .text('Show')
            .attr({ 'aria-pressed': 'false', 'aria-label': 'Show value' });
    }

    function open($block) {
        $block.find('.tssg-secret-saved').prop('hidden', true);
        $block.find('.tssg-secret-entry, .tssg-secret-cancel').prop('hidden', false);
        $block.find('.tssg-secret-replace').attr('aria-expanded', 'true');
        inputOf($block).trigger('focus');
    }

    // The focus on a control the field takes with it goes to Replace
    // before the field is hidden, so a keyboard is not dropped at the
    // top of the page.
    function close($block) {
        var held = $.contains($block[0], document.activeElement);

        empty(inputOf($block));
        $block.find('.tssg-secret-saved').prop('hidden', false);
        if (held) {
            $block.find('.tssg-secret-replace').trigger('focus');
        }
        $block.find('.tssg-secret-entry').prop('hidden', true);
        $block.find('.tssg-secret-replace').attr('aria-expanded', 'false');
    }

    var TSSGSecret = {
        has: function ($input) {
            return blockOf($input).attr('data-secret-saved') === '1'
                || String($input.val() || '').trim() !== '';
        },

        saved: function ($input, ends) {
            var $block = blockOf($input);
            if (!$block.length) return;

            ends = String(ends || '');

            $block.attr('data-secret-saved', '1');
            $block.find('.tssg-secret-ends').text(ends);
            $block.find('.tssg-secret-ends-line').prop('hidden', ends === '');
            close($block);
        },

        cleared: function ($input) {
            var $block = blockOf($input);
            if (!$block.length) return;

            $block.attr('data-secret-saved', '0');
            empty($input);
            $block.find('.tssg-secret-saved, .tssg-secret-cancel').prop('hidden', true);
            $block.find('.tssg-secret-entry').prop('hidden', false);
            $block.find('.tssg-secret-replace').attr('aria-expanded', 'false');
        },

        replaceable: function ($input, yes) {
            blockOf($input).find('.tssg-secret-replace').prop('hidden', !yes);
        },
    };

    window.TSSGSecret = TSSGSecret;

    $(document).on('click', '.tssg-secret-replace', function (e) {
        e.preventDefault();
        open($(this).closest('.tssg-secret'));
    });

    // The press begins before the field's blur, so the field is empty
    // by the time save-core is told it was left.
    $(document).on('pointerdown mousedown', '.tssg-secret-cancel', function () {
        empty(inputOf($(this).closest('.tssg-secret')));
    });

    $(document).on('click', '.tssg-secret-cancel', function (e) {
        e.preventDefault();
        close($(this).closest('.tssg-secret'));
    });

    $(document).on('keydown', '.tssg-secret-entry input', function (e) {
        if (e.key !== 'Escape') return;

        var $block = $(this).closest('.tssg-secret');
        if ($block.attr('data-secret-saved') !== '1') return;

        e.preventDefault();
        empty($(this));
        close($block);
    });

    // A pointer on Show leaves the focus where it is: the field is not
    // left, so nothing is saved until the person moves on.
    $(document).on('mousedown', '.tssg-secret .tssg-reveal-toggle', function (e) {
        e.preventDefault();
    });

    $(document).on('click', '.tssg-secret-remove', function (e) {
        e.preventDefault();

        var $btn   = $(this);
        var $input = inputOf($btn.closest('.tssg-secret'));
        var key    = $input.attr('data-autosave-key');

        if (!key || !window.TSSGAjax) return;

        window.TSSGAjax.confirmThen({
            title:        'Remove the key?',
            message:      $btn.attr('data-remove-question'),
            confirmLabel: 'Remove',
            cancelLabel:  'Go back',
        }, function () {
            $btn.prop('disabled', true);

            window.TSSGAjax.post('tssg_autosave_setting', { key: key, remove: 1 })
                .done(function (data) {
                    TSSGSecret.cleared($input);
                    if (window.TSSGSave) window.TSSGSave.showSavedFlash($input);

                    $(document).trigger('tssg:field-saved', [{
                        field:        key,
                        value:        '',
                        addressId:    null,
                        $field:       $input,
                        responseData: data || null,
                    }]);
                })
                .always(function () {
                    $btn.prop('disabled', false);
                });
        });
    });

    // A removal draws its own field (above), so its answer is left alone.
    $(document).on('tssg:field-saved', function (e, info) {
        if (!info || !info.$field || !info.$field.closest('.tssg-secret').length) return;

        var data = info.responseData || {};
        if (data.removed || typeof data.ends === 'undefined') return;

        TSSGSecret.saved(info.$field, data.ends);
    });

})(window, jQuery);
