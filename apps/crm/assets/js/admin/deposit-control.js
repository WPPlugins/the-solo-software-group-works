// assets/js/admin/deposit-control.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Deposit control behavior for the proposal deposit section.
 *
 * A segmented toggle picks the mode, and the hint under it swaps
 * to match:
 *   none    -> amount and due term are cleared and the body hides
 *   flat    -> manual amount, deposit_is_percent = 0
 *   percent -> manual amount, deposit_is_percent = 1
 *
 * Percent is absent on a document without line items, so the
 * conversion and the preview below simply never fire there.
 *
 * An amount above zero is what every consumer reads as "there is a
 * deposit", so No deposit clears the amount rather than storing a
 * flag of its own. It clears the due term with it, and turning a
 * deposit back on restores the Billing default, so the pair is
 * never left half-set.
 *
 * Switching between flat and percent converts the entered number
 * against the current total, preserving the deposit the admin
 * meant rather than reading a dollar figure as a percentage. With
 * no total to convert against (a custom proposal has no line
 * items) the number is left alone.
 *
 * Each mutation writes a field and fires its native change, so the
 * standard autosave persists it and amount-field.js swaps the
 * in-field symbol. is_percent is written before the amount so the
 * preview never paints from a half-updated pair.
 *
 * Requires: jQuery, TSSGFormat
 * Coordinates with: totals-core.js (tssg:totals-recomputed).
 */

(function (window, $) {
    'use strict';

    function init() {
        var $block = $('[data-deposit-control]').first();
        if (!$block.length) return;

        var state = { mode: $block.data('mode') || 'none' };

        var defaultDue = String($block.data('default-due') || 'immediately');

        var $modeGroup = $block.find('.tssg-deposit-modes');
        var $hints     = $block.find('[data-deposit-hint]');
        var $body      = $block.find('[data-deposit-body]');
        var $amount    = $block.find('#tssg-amount-deposit_amount');
        var $isPercent = $block.find('#deposit_is_percent');
        var $due       = $block.find('[data-field="deposit_due"]');
        var $computed  = $block.find('#tssg-deposit-computed');

        // -- Segment clicks

        $modeGroup.on('click', '.tssg-segmented-toggle__option', function () {
            var newMode = String($(this).data('deposit-mode-opt'));
            if (newMode === state.mode) return;

            applyMode(newMode);
        });

        // -- Mode application

        function applyMode(mode) {
            var wasNone = (state.mode === 'none');

            if (mode === 'none') {
                writeField($amount, '');
                writeField($due, '');
            } else {
                var nowPercent = (mode === 'percent');
                var converted  = convertedAmount(nowPercent);

                writeField($isPercent, nowPercent ? '1' : '0');
                if (converted !== null) {
                    writeField($amount, converted);
                }
                // Restore the due term exactly when No deposit cleared
                // it. Forced, because a select with no blank option
                // already displays its first choice while the column
                // holds null, so the values can read equal when they
                // are not.
                if (wasNone) {
                    writeField($due, defaultDue, true);
                }
            }

            state.mode = mode;
            setActive(mode);
            showHint(mode);
            $block.attr('data-mode', mode);
            $body.toggle(mode !== 'none');

            updateComputed();
        }

        // Each mode explains itself. Every hint ships in the markup and
        // only the active one shows, so no copy is built in JS.
        function showHint(mode) {
            $hints.each(function () {
                var $hint = $(this);
                $hint.toggle(String($hint.data('deposit-hint')) === mode);
            });
        }

        function setActive(mode) {
            $modeGroup.find('.tssg-segmented-toggle__option').each(function () {
                var match = String($(this).data('deposit-mode-opt')) === mode;
                $(this).toggleClass('is-active', match)
                       .attr('aria-checked', match ? 'true' : 'false');
            });
        }

        // -- Field writes (native change drives autosave)

        function writeField($field, value, force) {
            if (!$field.length) return;
            if (!force && String($field.val()) === String(value)) return;
            $field.val(value).trigger('change');
        }

        /**
         * Converted amount when moving between percent and flat so
         * the deposit itself is preserved. null when no conversion
         * applies.
         *
         * @param  {boolean} nowPercent
         * @returns {number|null}
         */
        function convertedAmount(nowPercent) {
            var wasPercent = String($isPercent.val()) === '1';
            if (wasPercent === nowPercent) return null;

            var raw   = window.TSSGFormat.parseCurrency($amount.val());
            var total = window.TSSGFormat.parseCurrency($('#tssg-total').text());
            if (raw <= 0 || total <= 0) return null;

            if (nowPercent) {
                return Math.round((raw / total) * 100 * 100) / 100;
            }

            return parseFloat(roundedShare(total, raw)) || 0;
        }

        // A percent of the total, rounded as the server rounds money:
        // half away from zero on the digits, through TSSGFormat. The
        // float is cut to six places first, which holds every digit of
        // a two-place total times a two-place percent, so 2012.675
        // reads 2,012.68 as the invoice will, where toFixed(2) on the
        // float, 2012.67499..., read 2,012.67.
        function roundedShare(total, percent) {
            return window.TSSGFormat.roundMoney((total * (percent / 100)).toFixed(6));
        }

        // -- Computed preview (percent mode only)

        function updateComputed() {
            if (!$computed.length) return;

            var amount = parseFloat($amount.val()) || 0;

            if (String($isPercent.val()) !== '1' || amount <= 0) {
                $computed.text('');
                return;
            }

            var total = window.TSSGFormat.parseCurrency($('#tssg-total').text());
            $computed.text(
                total > 0
                    ? '= ' + window.TSSGFormat.fmtCurrency(roundedShare(total, amount))
                    : ''
            );
        }

        $amount.on('input', updateComputed);
        $(document).on('tssg:totals-recomputed.tssgdeposit', updateComputed);

        updateComputed();
    }

    $(init);

}(window, jQuery));
