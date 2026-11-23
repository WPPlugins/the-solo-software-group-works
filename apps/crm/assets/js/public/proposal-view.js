// assets/js/public/proposal-view.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Client-facing proposal view page interactions.
 *
 * Reads config from window.tssgPageConfig via TSSGPublic.cfg().
 *
 * Handles:
 *   1. Document rendering in a sandboxed iframe: the config carries
 *      the document fragment and the URLs of the two stylesheets the
 *      frame links (sizing via JS, styling via CSS class)
 *   2. Reject form toggle
 *   3. Optional items live total recalculation, taxed line by
 *      line as the server will (TSSGLineTax)
 *   4. Terms scroll tracking (enables accept button)
 *   5. Signature soft validation (name mismatch warning)
 *
 * Requires: TSSGPublic (public-core.js), TSSGLineTax (shared/line-tax.js)
 */

(function () {
    'use strict';

    var cfg = window.TSSGPublic ? TSSGPublic.cfg() : {};

    // -- 1. Render document in inline iframe
    //
    // cfg.documentHtml is the document fragment (the .proposal-doc
    // block), not a page, so it is shown inside a wrapper document
    // that links the bundled fonts and assets/css/public/document.css
    // from the URLs the config carries. A missing URL skips its link.
    //
    // Width / min-height come from .pv-document-iframe in public.css.
    // The height is set dynamically here because it depends on the
    // rendered content; that's a legitimate carve-out for inline style.

    var docContainer = document.getElementById('pv-document');

    function attr(value) {
        return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
    }

    function wrapDocument(fragment) {
        var links = '';

        if (cfg.fontsCssUrl) {
            links += '<link rel="stylesheet" href="' + attr(cfg.fontsCssUrl) + '">';
        }
        if (cfg.documentCssUrl) {
            links += '<link rel="stylesheet" href="' + attr(cfg.documentCssUrl) + '">';
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            + '<meta name="viewport" content="width=device-width, initial-scale=1">'
            + links
            + '</head><body class="tssg-document">' + fragment + '</body></html>';
    }

    // The wrapper goes in as srcdoc rather than through
    // document.write(), as the admin preview does: a written frame
    // has no URL of its own, and WordPress Playground's service
    // worker answered its stylesheet requests with 404, which showed
    // the document unstyled there. The frame's document exists once
    // it has loaded, so the font reflow is bound then.
    if (docContainer && cfg.documentHtml) {
        var iframe = document.createElement('iframe');
        iframe.setAttribute('sandbox',     'allow-same-origin');
        iframe.setAttribute('frameborder', '0');
        iframe.className = 'pv-document-iframe';
        docContainer.appendChild(iframe);

        function resizeIframe() {
            try {
                var body = iframe.contentDocument.body;
                if (body) {
                    iframe.style.height = Math.min(
                        Math.max(body.scrollHeight + 40, 400),
                        2000
                    ) + 'px';
                }
            } catch (e) {
                iframe.style.height = '600px';
            }
        }

        iframe.onload = function () {
            resizeIframe();

            // The linked fonts arrive after load and reflow the height.
            var doc = iframe.contentDocument;
            if (doc && doc.fonts && doc.fonts.ready) {
                doc.fonts.ready.then(resizeIframe);
            }
        };

        iframe.srcdoc = wrapDocument(cfg.documentHtml);
    }

    // -- 2. Toggle reject form

    var showRejectBtn = document.getElementById('pv-show-reject');
    var rejectForm    = document.getElementById('pv-reject-form');

    // Decline says whether its form is open (aria-expanded), which a
    // reader who does not see the form appear has no other way to know.
    if (showRejectBtn && rejectForm) {
        showRejectBtn.addEventListener('click', function () {
            var open = rejectForm.classList.toggle('is-open');
            showRejectBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // -- 3. Optional items live total

    var optionalsContainer = document.getElementById('pv-optionals');
    var liveTotal          = document.getElementById('pv-live-total');
    var selectedInputs     = document.getElementById('pv-selected-items-inputs');

    if (optionalsContainer && liveTotal) {
        var currSym        = cfg.currencySymbol     || '$';
        var separators     = cfg.numberSeparators   || [',', '.'];
        var symbolPosition = cfg.currencyPosition   || 'before';
        var decimals       = cfg.currencyDecimals === 0 ? 0 : 2;
        var discountAmount = cfg.discountAmount     || 0;
        var discountPct    = cfg.discountIsPercent  || false;
        var taxRate        = cfg.taxRate            || 0;
        var checkboxes     = optionalsContainer.querySelectorAll('.pv-optional-check');

        // The total in the site's own format, as the server prints
        // every other figure on the page: its grouping, its decimal
        // mark and the symbol where the site puts it
        // (FormatUtils::currency, which input-format.js mirrors in
        // the editor). The total here is never below zero.
        function formatMoney(cents) {
            var parts  = (cents / 100).toFixed(decimals).split('.');
            var whole  = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, separators[0]);
            var number = parts.length > 1 ? whole + (separators[1] || '.') + parts[1] : whole;
            var symbol = currSym.replace(/\s+$/, '');

            if (symbolPosition === 'after')        return number + symbol;
            if (symbolPosition === 'after_space')  return number + ' ' + symbol;
            if (symbolPosition === 'before_space') return symbol + ' ' + number;

            return currSym + number;
        }

        // Whole cents, so the figure matches the one the server
        // saves when the proposal is accepted.
        function toCents(amount) {
            return Math.round((parseFloat(amount) || 0) * 100);
        }

        var requiredLines = (cfg.requiredLines || []).map(function (line) {
            return { cents: toCents(line.amount), taxable: !!line.taxable };
        });

        function recalc() {
            var lines       = requiredLines.slice();
            var selectedIds = [];

            checkboxes.forEach(function (cb) {
                if (cb.checked) {
                    lines.push({ cents: toCents(cb.dataset.amount), taxable: cb.dataset.taxable !== '0' });
                    selectedIds.push(cb.dataset.itemId);
                }
            });

            var subtotal = lines.reduce(function (sum, line) { return sum + line.cents; }, 0);

            // The discount as the server takes it: a percentage of the
            // subtotal or the flat amount, never more than the subtotal.
            var discount = 0;
            if (discountAmount > 0) {
                discount = discountPct
                    ? Math.round(subtotal * discountAmount / 100)
                    : toCents(discountAmount);
                discount = Math.min(discount, subtotal);
            }

            // Tax on the taxable lines only, after their share of the
            // discount (TSSGLineTax, the editor's own arithmetic).
            var total = subtotal - discount + window.TSSGLineTax.tax(lines, discount, taxRate);

            liveTotal.textContent = formatMoney(Math.max(total, 0));

            if (selectedInputs) {
                selectedInputs.innerHTML = '';
                selectedIds.forEach(function (id) {
                    var input = document.createElement('input');
                    input.type  = 'hidden';
                    input.name  = 'selected_items[]';
                    input.value = id;
                    selectedInputs.appendChild(input);
                });
            }
        }

        checkboxes.forEach(function (cb) { cb.addEventListener('change', recalc); });
        recalc();
    }

    // -- 4. Terms scroll tracking

    var termsBox  = document.getElementById('pv-terms-scroll');
    var termsHint = document.getElementById('pv-terms-hint');
    var acceptBtn = document.getElementById('pv-accept-btn');

    if (termsBox && acceptBtn) {
        if (termsHint) termsHint.classList.add('is-visible');

        function enableAccept() {
            acceptBtn.disabled = false;
            if (termsHint) termsHint.classList.remove('is-visible');
        }

        // If terms fit without scrolling, enable immediately.
        if (termsBox.scrollHeight <= termsBox.clientHeight + 5) {
            enableAccept();
        }

        termsBox.addEventListener('scroll', function () {
            var atEnd = termsBox.scrollTop + termsBox.clientHeight
                        >= termsBox.scrollHeight - 10;
            if (atEnd) enableAccept();
        });
    }

    // -- 5. Signature soft validation

    var sigInput = document.getElementById('pv-signature');
    var sigWarn  = document.getElementById('pv-sig-warning');

    if (sigInput && sigWarn) {
        sigInput.addEventListener('blur', function () {
            var typed      = (sigInput.value || '').trim().toLowerCase();
            var clientName = (sigInput.dataset.clientName || '').trim().toLowerCase();

            if (!typed || !clientName) {
                sigWarn.hidden = true;
                return;
            }

            var typedWords  = typed.split(/\s+/);
            var clientWords = clientName.split(/\s+/);
            var hasMatch    = typedWords.some(function (w) {
                return w.length > 1 && clientWords.some(function (cw) {
                    return cw.indexOf(w) !== -1 || w.indexOf(cw) !== -1;
                });
            });

            sigWarn.hidden = hasMatch;
        });

        sigInput.addEventListener('focus', function () {
            sigWarn.hidden = true;
        });
    }

})();
