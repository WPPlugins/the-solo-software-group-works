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
 * Tax is one percent rate for the document (e.g. 8.5, up to four
 * decimals); a blank or zero rate means no tax, and a line whose
 * taxable switch is off is left out. The arithmetic is TSSGLineTax's
 * (shared/line-tax.js), the browser's copy of
 * CalculationUtils::computeLineTax() in integer cents, so the
 * preview matches the save to the cent. Where rates are named, the
 * select beside the percentage picks one and the field shows for
 * Other only. No include-tax toggle.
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
 *   taxRateRefSel        string  default '#tssg-tax-rate-ref', the named-rate select where rates are named
 *   taxRateOtherSel      string  default '.tssg-tax-rate-other', the wrap of the percentage field, shown for Other
 *   lineItemRowSel       string  default '.tssg-line-item', the row an amount sits in
 *   lineItemTaxableSel   string  default '[data-li-field="taxable"]', the row's taxable switch; a row without one is taxable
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
 * Requires: jQuery, TSSGFormat, TSSGLineTax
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
        taxRateRefSel:       '#tssg-tax-rate-ref',
        taxRateOtherSel:     '.tssg-tax-rate-other',
        lineItemRowSel:      '.tssg-line-item',
        lineItemTaxableSel:  '[data-li-field="taxable"]',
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
            var lines    = getLines();
            var subtotal = getSubtotal(lines);
            var discount = getDiscount(subtotal);
            var after    = Math.max(subtotal - discount, 0);
            var tax      = getTax(lines, discount);
            var total    = Math.max(Math.round((subtotal - discount + tax) * 100) / 100, 0);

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

        // Each line as whole cents with its taxable switch; a row
        // that draws no switch (a proposal's read-only carried line,
        // an older template) is taxable, as every line once was.
        function getLines() {
            var lines = [];
            $(cfg.lineItemAmountSel).each(function () {
                var $amount  = $(this);
                var $taxable = $amount.closest(cfg.lineItemRowSel).find(cfg.lineItemTaxableSel);
                lines.push({
                    cents:   Math.round(window.TSSGFormat.parseCurrency($amount.val()) * 100),
                    taxable: !$taxable.length || $taxable.is(':checked'),
                    // A row that states another invoice's balance
                    // takes no share of the discount (line-tax.js).
                    discountable: $amount.closest(cfg.lineItemRowSel).attr('data-no-discount') !== '1',
                });
            });
            return lines;
        }

        function getSubtotal(lines) {
            var cents = 0;
            lines.forEach(function (line) { cents += line.cents; });
            return cents / 100;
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

        // The per-line pass, in TSSGLineTax (shared with the public
        // proposal's live total): one rate, read as text, applies to
        // every taxable line; blank or zero means no tax.
        function getTax(lines, discount) {
            return window.TSSGLineTax.tax(lines, Math.round(discount * 100), $(cfg.taxRateSel).val()) / 100;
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
        // A taxable switch moves the tax the moment it is flipped.
        $(document).on('change.tssgtotals', cfg.lineItemTaxableSel, recompute);

        // A named rate brings its percentage and hides the field;
        // Other shows the field with the percentage it held. The
        // select saves itself (tax_rate_ref) and the server sets the
        // percentage from the name, so the field is written here
        // without its own save.
        $section.on('change.tssgtotals', cfg.taxRateRefSel, function () {
            var $select = $(this);
            var named   = $select.val() !== '';

            if (named) {
                $(cfg.taxRateSel).val($select.find('option:selected').attr('data-percent') || '');
            }
            $section.find(cfg.taxRateOtherSel).prop('hidden', named);
            recompute();

            if (!named) {
                $(cfg.taxRateSel).trigger('focus');
            }
        });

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
