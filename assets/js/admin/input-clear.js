// assets/js/admin/input-clear.js
// Copyright © 2026 The Solo Software Group

/**
 * Inline clear button for single-line autosave inputs.
 *
 * Injects a small x button inside the right edge of any
 * input.autosave-field or input.autosave-setting that is
 * focused and has content. Hidden otherwise.
 *
 * Tapping clear empties the value and triggers the normal
 * autosave blur flow so the field saves immediately.
 *
 * Skips: textarea, select, checkbox -- these have their own
 * clear patterns (textarea has the corner buttons).
 *
 * The button needs a wrapper around the input, and wrapping moves
 * the input in the document, which takes focus from it. So an input
 * is wrapped before anyone can be in it: on page load, and as it
 * arrives for one added later (a line card, a redrawn region). One
 * focused in the very task that added it (a new line's first field)
 * is wrapped as that task ends and given its focus back; never from
 * inside the focus event, where jQuery's own focus dispatch throws
 * on a focus given again.
 *
 * Requires: jQuery
 */

(function ($) {
    'use strict';

    const SELECTOR  = 'input.autosave-field, input.autosave-setting';
    const SKIP_TYPES = ['checkbox', 'radio', 'file', 'hidden', 'submit'];

    function shouldApply($input) {
        const type = ($input.attr('type') || 'text').toLowerCase();
        return !SKIP_TYPES.includes(type);
    }

    /**
     * Get or create the clear button for an input.
     * Wraps the input in .field-input-wrap if not already wrapped.
     *
     * @param  {jQuery} $input
     * @returns {jQuery}
     */
    function getOrCreateButton($input) {
        let $wrap = $input.parent('.field-input-wrap');

        if (!$wrap.length) {
            const focused = document.activeElement === $input[0];

            $input.wrap('<div class="field-input-wrap"></div>');
            $wrap = $input.parent('.field-input-wrap');

            if (focused) $input[0].focus();
        }

        let $btn = $wrap.find('.field-clear-btn');

        if (!$btn.length) {
            $btn = $(
                '<button type="button"' +
                ' class="field-clear-btn"' +
                ' aria-label="Clear field"' +
                ' tabindex="-1">' +
                '<span class="dashicons dashicons-no-alt"></span>' +
                '</button>'
            );
            $wrap.append($btn);
        }

        return $btn;
    }

    function updateVisibility($input) {
        if (!shouldApply($input)) return;

        const $btn     = getOrCreateButton($input);
        const hasValue = ($input.val() || '').length > 0;
        const focused  = $input.is(':focus');

        $btn.toggleClass('is-visible', hasValue && focused);
    }

    // Show on focus. An input not wrapped yet is left to the end of
    // the task: the observer wraps it there, or this does.
    $(document).on('focus', SELECTOR, function () {
        const $input = $(this);

        if ($input.parent('.field-input-wrap').length) {
            updateVisibility($input);
            return;
        }

        window.setTimeout(function () { updateVisibility($input); }, 0);
    });

    // Update as user types
    $(document).on('input', SELECTOR, function () {
        updateVisibility($(this));
    });

    // Hide on blur -- delay so button click registers first
    $(document).on('blur', SELECTOR, function () {
        const $input = $(this);
        setTimeout(function () {
            $input.parent('.field-input-wrap')
                  .find('.field-clear-btn')
                  .removeClass('is-visible');
        }, 150);
    });

    // Prevent mousedown from stealing focus before click fires
    $(document).on('mousedown', '.field-clear-btn', function (e) {
        e.preventDefault();
    });

    // Clear + save
    $(document).on('click', '.field-clear-btn', function () {
        const $input = $(this)
            .closest('.field-input-wrap')
            .find(SELECTOR);

        if (!$input.length) return;

        // Force save-core to see a change by dirtying original-value
        $input.data('original-value', '__clear__');
        $input.val('').trigger('focus').trigger('input');
        updateVisibility($input);
        $input.trigger('blur');
    });

    // Init on page load, then as inputs arrive
    function prepare($inputs) {
        $inputs.each(function () {
            if (shouldApply($(this))) {
                getOrCreateButton($(this));
            }
        });
    }

    prepare($(SELECTOR));

    if (window.MutationObserver && document.body) {
        new MutationObserver(function (records) {
            records.forEach(function (record) {
                $(record.addedNodes).each(function () {
                    if (this.nodeType !== 1) return;
                    prepare($(this).find(SELECTOR).addBack(SELECTOR));
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

}(jQuery));
