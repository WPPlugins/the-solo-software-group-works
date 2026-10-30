// assets/js/admin/discount-control.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Discount control behavior for the edit-mode totals grid.
 *
 * Collapsed behind an "Add a discount" link; clicking it expands
 * the block (the field-toggle pattern). A green segmented toggle
 * then picks the source:
 *   promo   -> the DiscountCodeApply widget
 *   percent -> manual amount, discount_is_percent = 1
 *   flat    -> manual amount, discount_is_percent = 0
 *
 * The clear X wipes whatever source is active (manual amount or
 * applied code), resets to flat, and collapses the block.
 *
 * Only one source is ever active:
 *   - into promo: the manual amount is cleared
 *   - out of promo with a code: the code is removed first, then
 *     the manual source takes over
 *   - percent <-> flat: the entered number is converted so the
 *     effective discount is preserved
 *
 * Each mutation writes a field and fires its native change, so
 * the standard autosave persists it, amount-field.js swaps the
 * $ / % symbol, and totals-core recomputes. is_percent is set
 * before the amount so the recompute never reads a half-updated
 * state (no stale flash).
 *
 * Removing a code directly leaves the toggle on promo and shows
 * the widget's "Code Removed" line; only a pending mode switch
 * moves off promo.
 *
 * Requires: jQuery, TSSGFormat
 * Coordinates with: promo-code-apply.js (tssg:promo-applied /
 * tssg:promo-removed), totals-core.js (tssg:discount-changed).
 */

(function (window, $) {
    'use strict';

    // Expand on the Add link (scoped so it does not collide with
    // the client page's own field-toggle handler).
    $(document).on('click', '.tssg-discount-toggle-wrap .field-toggle-link',
        function (e) {
            e.preventDefault();
            var $wrap = $(this).closest('.field-toggle-wrap');
            $wrap.addClass('is-open');
            $wrap.find('.tssg-discount-block input[type="text"]:visible')
                 .first().focus();
        }
    );

    function init() {
        var $block = $('[data-discount-control]').first();
        if (!$block.length) return;

        var state = { mode: $block.data('mode') || 'flat', pending: null };

        var $wrap       = $block.closest('.field-toggle-wrap');
        var $modeGroup  = $block.find('.tssg-discount-modes');
        var $promoBody  = $block.find('[data-discount-body="promo"]');
        var $manualBody = $block.find('[data-discount-body="manual"]');
        var $amount     = $block.find('#tssg-amount-discount_amount');
        var $isPercent  = $block.find('#discount_is_percent');

        // -- Segment clicks

        $modeGroup.on('click', '.tssg-segmented-toggle__option', function () {
            var newMode = String($(this).data('discount-mode-opt'));
            if (newMode === state.mode) return;

            // Leaving promo with a live code: remove it first, then
            // complete the switch when promo-code-apply confirms.
            if (state.mode === 'promo' && hasAppliedCode()) {
                state.pending = newMode;
                triggerPromoRemove();
                return;
            }

            applyMode(newMode);
        });

        // -- Clear X: wipe the discount and collapse

        $block.find('[data-discount-clear]').on('click', function () {
            if (hasAppliedCode()) {
                triggerPromoRemove();
            }
            clearManualAmount();
            resetToFlat();
            $wrap.removeClass('is-open');
            $(document).trigger('tssg:discount-changed');
        });

        // -- Promo widget feedback

        $(document).on('tssg:promo-applied.tssgdiscount', function () {
            state.pending = null;
            state.mode = 'promo';
            setActive('promo');
            showBody('promo');
            $block.attr('data-mode', 'promo');
        });

        $(document).on('tssg:promo-removed.tssgdiscount', function () {
            if (state.pending) {
                var next = state.pending;
                state.pending = null;
                applyMode(next);
                return;
            }
            // Direct removal: stay on promo, ready for a new code.
            $(document).trigger('tssg:discount-changed');
        });

        // -- Mode application

        function applyMode(mode) {
            if (mode === 'promo') {
                // The manual amount stays until a code is actually
                // applied, so switching to Promo and back does not
                // lose the number. PromoCodeService::apply writes the
                // same columns, so there is no double-count.
                showBody('promo');
            } else {
                var nowPercent = (mode === 'percent');
                var converted  = convertedAmount(nowPercent);
                writeIsPercent(nowPercent ? '1' : '0');
                if (converted !== null) {
                    $amount.val(converted).trigger('change');
                }
                showBody('manual');
            }

            state.mode = mode;
            setActive(mode);
            $block.attr('data-mode', mode);

            $(document).trigger('tssg:discount-changed');
        }

        function resetToFlat() {
            writeIsPercent('0');
            showBody('manual');
            setActive('flat');
            state.mode = 'flat';
            state.pending = null;
            $block.attr('data-mode', 'flat');
        }

        // -- Field writes (native change drives autosave + recompute)

        function clearManualAmount() {
            if (!$amount.val()) return;
            $amount.val('').trigger('change');
        }

        function writeIsPercent(value) {
            if (String($isPercent.val()) === String(value)) return;
            $isPercent.val(value).trigger('change');
        }

        /**
         * Converted amount when moving between percent and flat so
         * the resulting discount is preserved. null when no
         * conversion applies.
         */
        function convertedAmount(nowPercent) {
            var wasPercent = String($isPercent.val()) === '1';
            if (wasPercent === nowPercent) return null;

            var raw = window.TSSGFormat.parseCurrency($amount.val());
            var subtotal = window.TSSGFormat.parseCurrency($('#tssg-subtotal').text());
            if (raw <= 0 || subtotal <= 0) return null;

            var converted = nowPercent
                ? (raw / subtotal) * 100
                : (raw / 100) * subtotal;

            return Math.round(converted * 100) / 100;
        }

        // -- View toggles

        function showBody(which) {
            $promoBody.toggle(which === 'promo');
            $manualBody.toggle(which === 'manual');
        }

        function setActive(mode) {
            $modeGroup.find('.tssg-segmented-toggle__option').each(function () {
                var match = String($(this).data('discount-mode-opt')) === mode;
                $(this).toggleClass('is-active', match)
                       .attr('aria-checked', match ? 'true' : 'false');
            });
        }

        // -- Promo helpers

        function hasAppliedCode() {
            var $applied = $promoBody.find('.tssg-promo-applied');
            return $applied.length > 0 && $applied.is(':visible');
        }

        function triggerPromoRemove() {
            var btn = $promoBody.find('[data-role="remove"]')[0];
            if (btn) btn.click();
        }
    }

    $(init);

}(window, jQuery));
