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
            $input.wrap('<div class="field-input-wrap"></div>');
            $wrap = $input.parent('.field-input-wrap');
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

    // Show on focus
    $(document).on('focus', SELECTOR, function () {
        updateVisibility($(this));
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

    // Init on page load
    $(SELECTOR).each(function () {
        if (shouldApply($(this))) {
            getOrCreateButton($(this));
        }
    });

}(jQuery));
