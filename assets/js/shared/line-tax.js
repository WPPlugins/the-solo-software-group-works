// assets/js/shared/line-tax.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGLineTax -- a document's tax from its lines, in integer cents.
 *
 * The browser's copy of CalculationUtils::computeLineTax() for a
 * document that carries one rate: the discount is shared across the
 * lines above zero in proportion to them by largest remainder, the
 * taxable lines' amounts less their shares are taxed together, and
 * the result is rounded half away from zero once. Every step stays
 * in whole numbers a Number holds exactly, so a preview drawn from
 * it matches the figure the server saves to the cent.
 *
 * Shared by the admin editor's live totals (totals-core.js) and the
 * public proposal's live total (proposal-view.js), so the two cannot
 * drift apart. No jQuery and no DOM: figures in, a figure out.
 *
 * Usage:
 *   var cents = TSSGLineTax.tax(
 *       [{ cents: 60000, taxable: false }, { cents: 40000, taxable: true }],
 *       0,        // the discount, in cents
 *       '9'       // the rate as typed, up to four decimals
 *   );            // 3600
 */

(function (window) {
    'use strict';

    // '8.375' as 83750 ten-thousandths, '9' as 90000; a blank, a
    // negative or anything that is not a percentage is no rate.
    function rateScaled(value) {
        var match = /^\s*(\d{1,3})(?:\.(\d{0,4})\d*)?\s*$/.exec(String(value == null ? '' : value));
        if (!match) return 0;
        return parseInt(match[1], 10) * 10000 + parseInt(((match[2] || '') + '0000').slice(0, 4), 10);
    }

    // Largest remainder, as Money::allocate(): each part is the floor
    // of its exact share and the leftover cents go one at a time to
    // the largest remainders, the earlier line first on a tie, so the
    // parts sum to the whole.
    function allocate(total, weights) {
        var sum   = weights.reduce(function (a, b) { return a + b; }, 0);
        var parts = weights.map(function () { return 0; });
        if (total <= 0 || sum <= 0) return parts;

        // total x weight can pass what a Number holds exactly on a
        // very large document, so the product is a BigInt where the
        // browser has one.
        var exact  = typeof BigInt === 'function';
        var rems   = [];
        var handed = 0;
        weights.forEach(function (weight, i) {
            var product = exact ? BigInt(total) * BigInt(weight) : total * weight;
            var divisor = exact ? BigInt(sum) : sum;
            parts[i] = exact ? Number(product / divisor) : Math.floor(product / divisor);
            rems.push({ index: i, rem: Number(product % divisor) });
            handed += parts[i];
        });

        rems.sort(function (a, b) { return (b.rem - a.rem) || (a.index - b.index); });
        for (var k = 0; k < total - handed; k++) parts[rems[k].index] += 1;
        return parts;
    }

    // lines: [{ cents: integer, taxable: bool, discountable: bool }].
    // A line below zero takes no share of the discount and counts at
    // its own amount; nor does one with discountable false, a balance
    // carried from another invoice. A line that does not say is
    // discountable, as every line was.
    function tax(lines, discountCents, rate) {
        var scaled = rateScaled(rate);
        if (scaled <= 0) return 0;

        var weights = lines.map(function (line) { return line.cents > 0 && line.discountable !== false ? line.cents : 0; });
        var shares  = allocate(discountCents, weights);
        var taxable = 0;
        lines.forEach(function (line, i) {
            if (line.taxable) taxable += line.cents - shares[i];
        });
        if (taxable <= 0) return 0;

        // taxable cents x rate, over a million, rounded half away
        // from zero: 900.00 at 8.375 is 75.375, so 75.38. The cents
        // are taken in two halves so the product never leaves the
        // integers a Number holds exactly.
        var high    = Math.floor(taxable / 1000000);
        var low     = taxable % 1000000;
        var lowPart = low * scaled;
        var cents   = high * scaled + Math.floor(lowPart / 1000000);
        if ((lowPart % 1000000) * 2 >= 1000000) cents += 1;
        return cents;
    }

    window.TSSGLineTax = {
        tax:        tax,
        allocate:   allocate,
        rateScaled: rateScaled,
    };

})(window);
