// assets/js/admin/totals-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGTotals - client-side totals recompute for invoice / proposal.
 *
 * init(opts) returns { recompute }.
 *
 * The client recompute is the single source of truth for the
 * displayed totals: it runs synchronously on every line item,
 * discount, tax, or currency change and paints the grid, the
 * resulting discount (manual and promo), the balance, and the
 * sidebar info panel. Autosave still persists each field and the
 * server still recomputes stored totals on commit, but the screen
 * is driven entirely from this instant recompute, so a mode
 * switch or a clear never flashes a stale figure.
 *
 * Tax is a single percent rate (e.g. 8.5); a blank or zero rate
 * means no tax. No include-tax toggle.
 *
 * opts:
 *   section              jQuery  totals section root (defaults to #tssg-totals-section)
 *   gridSel              string  default '.tssg-totals-grid'
 *   subtotalSel          string  default '#tssg-subtotal'
 *   taxAmountSel         string  default '#tssg-tax-amount'
 *   totalSel             string  default '#tssg-total'
 *   discountComputedSel  string  default '#tssg-discount-computed'
 *   promoAmountSel       string  default '.tssg-promo-result-amount'
 *   infoTotalSel         string  default '#tssg-info-total'
 *   infoBalanceSel       string  default '#tssg-info-balance'
 *   discountInputSel     string  default '#tssg-amount-discount_amount'
 *   isPercentSel         string  default '#discount_is_percent'
 *   taxRateSel           string  default '#tssg-amount-tax_rate'
 *   lineItemAmountSel    string  default '#tssg-line-items-section .tssg-line-item .tssg-li-amount'
 *   computeBalance       fn(totals) -> number
 *   balanceTarget        jQuery / selector for the balance display node
 *   onRecompute          fn(totals)
 *
 * Currency: the grid carries data-currency. On init the client
 * formatter is pinned to it and money is re-rendered; on a
 * currency-field save it re-points and recomputes, firing
 * tssg:currency-changed for server-rendered regions and the
 * line-item previews.
 *
 * Requires: jQuery, TSSGFormat
 */

(function (window, $) {
    'use strict';

    var DEFAULTS = {
        gridSel:             '.tssg-totals-grid',
        subtotalSel:         '#tssg-subtotal',
        taxAmountSel:        '#tssg-tax-amount',
        totalSel:            '#tssg-total',
        discountComputedSel: '#tssg-discount-computed',
        promoAmountSel:      '.tssg-promo-result-amount',
        infoTotalSel:        '#tssg-info-total',
        infoBalanceSel:      '#tssg-info-balance',
        discountInputSel:    '#tssg-amount-discount_amount',
        isPercentSel:        '#discount_is_percent',
        taxRateSel:          '#tssg-amount-tax_rate',
        lineItemAmountSel:   '#tssg-line-items-section .tssg-line-item .tssg-li-amount',
    };

    function init(opts) {
        var cfg = $.extend({}, DEFAULTS, opts || {});

        var $section = cfg.section || $('#tssg-totals-section');
        if (!$section.length) return { recompute: function () {} };

        // Drop bindings from a previous init (the invoice page swaps
        // payment rows on a view refresh and re-inits).
        $section.off('.tssgtotals');
        $(document).off('.tssgtotals');

        var $grid      = $section.find(cfg.gridSel);
        var $subtotal  = $(cfg.subtotalSel);
        var $taxAmount = $(cfg.taxAmountSel);
        var $total     = $(cfg.totalSel);
        var $balance   = cfg.balanceTarget
            ? (cfg.balanceTarget.jquery ? cfg.balanceTarget : $(cfg.balanceTarget))
            : $();

        applyCurrency($grid.data('currency'), false);

        function recompute() {
            var subtotal = getSubtotal();
            var discount = getDiscount(subtotal);
            var after    = Math.max(subtotal - discount, 0);
            var tax      = getTax(after);
            var total    = Math.max(after + tax, 0);

            $subtotal.text(fmt(subtotal));
            $taxAmount.text(fmt(tax));
            $total.text(fmt(total));
            $(cfg.infoTotalSel).text(fmt(total));
            paintDiscount(discount);

            var balance = null;
            if (typeof cfg.computeBalance === 'function') {
                balance = cfg.computeBalance({
                    subtotal: subtotal, discount: discount,
                    tax: tax, total: total,
                });
                if ($balance.length) $balance.text(fmt(balance));
                $(cfg.infoBalanceSel).text(fmt(balance));
            }

            var payload = {
                subtotal: subtotal, discount: discount,
                tax: tax, total: total, balance: balance,
            };
            if (typeof cfg.onRecompute === 'function') cfg.onRecompute(payload);
            $(document).trigger('tssg:totals-recomputed', [payload]);
        }

        // Paint both discount displays so whichever is visible (the
        // manual computed or the applied-promo amount) stays current.
        function paintDiscount(discount) {
            // Bare value; the is-deduction CSS parens carry the sign.
            var text = discount > 0 ? fmt(discount) : '';
            $(cfg.discountComputedSel).text(text);
            $(cfg.promoAmountSel).text(text);
        }

        function fmt(value) {
            return window.TSSGFormat.fmtCurrency(value);
        }

        function getSubtotal() {
            var sum = 0;
            $(cfg.lineItemAmountSel).each(function () {
                sum += window.TSSGFormat.parseCurrency($(this).val());
            });
            return Math.round(sum * 100) / 100;
        }

        function getDiscount(subtotal) {
            var raw = window.TSSGFormat.parseCurrency($(cfg.discountInputSel).val());
            if (raw <= 0) return 0;
            if (isPercent()) {
                return Math.min(
                    Math.round(subtotal * (raw / 100) * 100) / 100,
                    subtotal
                );
            }
            return Math.min(raw, subtotal);
        }

        // Tax rate is a percentage; blank or zero means no tax.
        function getTax(after) {
            var rate = parseFloat($(cfg.taxRateSel).val()) || 0;
            if (rate <= 0 || after <= 0) return 0;
            return Math.round(after * (rate / 100) * 100) / 100;
        }

        function isPercent() {
            return String($(cfg.isPercentSel).val()) === '1';
        }

        function applyCurrency(code, reformat) {
            if (!code || !window.TSSGFormat.setCurrency) return;
            window.TSSGFormat.setCurrency(code);
            if ($grid.length) $grid.attr('data-currency', code);
            if (reformat && window.TSSGFormat.refreshCurrencyFields) {
                window.TSSGFormat.refreshCurrencyFields();
            }
        }

        // -- Inputs feed the recompute

        $(document).on('tssg:line-item-changed.tssgtotals', recompute);
        $(document).on('tssg:discount-changed.tssgtotals', recompute);

        $section.on('input.tssgtotals change.tssgtotals',
            cfg.discountInputSel + ', ' + cfg.taxRateSel,
            recompute
        );

        // -- Currency change re-points the formatter and repaints

        $(document).on('tssg:field-saved.tssgtotals', function (e, info) {
            if (info && info.field === 'currency') {
                var code = info.value
                    || (window.TSSGLocale && window.TSSGLocale.currencyCode)
                    || 'USD';
                applyCurrency(code, true);
                recompute();
                $(document).trigger('tssg:currency-changed', [code]);
            }
        });

        recompute();
        return { recompute: recompute };
    }

    window.TSSGTotals = { init: init };

}(window, jQuery));
