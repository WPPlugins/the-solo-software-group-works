// assets/js/admin/input-format.js
// Copyright © 2026 The Solo Software Group

/**
 * Input formatting for phone, postal, EIN, and currency fields.
 *
 * Targets [data-format="phone"], [data-format="postal"],
 * [data-format="ein"], and [data-format="currency"].
 * Format rules supplied via TSSGLocale (localized in Enqueue.php).
 *
 * ── Phone ────────────────────────────────────────────────────────
 *   Formatted text always lives in the field. The server's
 *   sanitizePhone() strips formatting before storing, so sending
 *   "(803) 554-2233" is fine -- raw digits are what gets saved.
 *   Frontend validation strips \D before digit-count checks.
 *
 *   US/CA live progressive mask (defaultCountry = US or CA):
 *
 *     No leading 1 or +:
 *       1-3    ###
 *       4-6    (###) ###
 *       7-10   (###) ###-####       capped at 10
 *
 *     Leading 1 (with or without +):
 *       1      +1
 *       2-4    +1 (###             (partial area code)
 *       5-7    +1 (###) ###
 *       8-11   +1 (###) ###-####   capped at 11 total
 *
 *     Leading + non-1 (international):
 *       While typing: show +digits raw (can't resolve mid-entry)
 *       On blur: walk known country codes longest-first, apply mask
 *
 * ── Postal ───────────────────────────────────────────────────────
 *   input -> strip invalid chars for the active country
 *   blur  -> apply mask; US 5-digit ZIP triggers city/state autofill
 *
 * ── EIN ──────────────────────────────────────────────────────────
 *   Live mask: ##-####### (2 digits, dash, 7 digits = 9 total)
 *   Digits only, capped at 9.
 *
 * ── Country resolution (priority order) ─────────────────────────
 *   1. .address-country-select inside .address-block__fields
 *   2. .address-country-select inside .address-component
 *   3. TSSGLocale.defaultCountry
 *
 * Requires: TSSGLocale (window.TSSGLocale), jQuery
 */

(function ($) {
    'use strict';

    var Locale         = window.TSSGLocale    || {};
    var phoneFormats   = Locale.phoneFormats  || {};
    var postalFormats  = Locale.postalFormats || {};
    var defaultCountry = Locale.defaultCountry || 'US';
    var currencySymbols = Locale.currencySymbols || {};
    var currentCode     = Locale.currencyCode   || 'USD';
    var currSymbol      = Locale.currencySymbol  || '$';
    var zeroDecimal     = Locale.zeroDecimalCurrencies || [];
    var separators      = Locale.numberSeparators || [',', '.'];
    var symbolPosition  = Locale.currencyPosition || 'before';
    var thousandsSep    = separators[0];
    var decimalSep      = separators[1] || '.';

    // Swap the active currency symbol for a per-document override.
    // The format helpers read currSymbol at call time, so updating
    // it here re-points every subsequent render.
    function setCurrency(code) {
        if (!code) return;
        currentCode = code;
        currSymbol  = currencySymbols[code] || (code + ' ');
    }

    // ── Country resolution ────────────────────────────────────────

    function getCountry($field) {
        var $block = $field.closest('.address-block__fields');
        if ($block.length) {
            var bVal = $block.find('.address-country-select').val();
            if (bVal) return bVal;
        }

        var $component = $field.closest('.address-component');
        if ($component.length) {
            var cVal = $component.find('.address-country-select').val();
            if (cVal) return cVal;
        }

        return defaultCountry;
    }

    // ── Mask helpers ──────────────────────────────────────────────

    /**
     * Apply a digit-only mask. '#' = next digit, literals kept.
     * Stops when digits run out -- produces partial masks naturally.
     */
    function applyDigitMask(digits, mask) {
        var d   = 0;
        var out = '';
        for (var m = 0; m < mask.length && d < digits.length; m++) {
            out += mask[m] === '#' ? digits[d++] : mask[m];
        }
        return out;
    }

    /**
     * Apply a postal mask with letter (A) and digit (#) slots.
     * Returns uppercased raw when mask is 'mixed'.
     */
    function applyPostalMask(raw, mask) {
        if (!mask || mask === 'mixed') {
            return raw.toUpperCase();
        }

        var chars = raw.replace(/\s+/g, '').toUpperCase().split('');
        var i   = 0;
        var out = '';

        for (var m = 0; m < mask.length && i < chars.length; m++) {
            var ch = chars[i];
            if (mask[m] === '#') {
                if (!/\d/.test(ch)) break;
                out += ch; i++;
            } else if (mask[m] === 'A') {
                if (!/[A-Z]/.test(ch)) break;
                out += ch; i++;
            } else {
                out += mask[m];
                if (ch === mask[m]) i++;
            }
        }

        return out;
    }

    // ── Phone ─────────────────────────────────────────────────────

    var NORTH_AMERICA = ['US', 'CA'];

    /**
     * Format a digit string as a North American number.
     *
     * No leading 1:
     *   1-3    ###
     *   4-6    (###) ###
     *   7-10   (###) ###-####   capped at 10
     *
     * Leading 1 (country code):
     *   1      +1
     *   2-4    +1 (X...          partial area code
     *   5-7    +1 (###) ###
     *   8-11   +1 (###) ###-#### capped at 11 total
     *
     * @param  {string} digits  Raw digit string (no + or spaces)
     * @returns {string}
     */
    function formatNorthAmerica(digits) {
        // Leading 1 = country code -- no NANP area code starts with 1
        if (digits[0] === '1') {
            var d11 = digits.slice(0, 11); // cap at +1 + 10 local
            var local = d11.slice(1);       // digits after the 1

            if (local.length === 0) return '+1';
            if (local.length <= 3) {
                return '+1 (' + local;
            }
            if (local.length <= 6) {
                return '+1 ' + applyDigitMask(local, '(###) ###');
            }
            return '+1 ' + applyDigitMask(local, '(###) ###-####');
        }

        // Standard 10-digit NANP
        var d10 = digits.slice(0, 10); // cap at 10
        var len = d10.length;

        if (len <= 3) return d10;
        if (len <= 6)  return applyDigitMask(d10, '(###) ###');
        return applyDigitMask(d10, '(###) ###-####');
    }

    /**
     * Handle a value that starts with '+'.
     *
     * While typing: show +digits raw if country code is not yet
     * resolvable. The blur handler will call resolveInternational()
     * for a final clean pass.
     *
     * If the digits after + start with 1, defer to formatNorthAmerica
     * immediately (1 is unambiguous as a NANP country code).
     *
     * @param  {string} digits  Digit string AFTER stripping the '+'
     * @returns {string}
     */
    function formatPlusPrefix(digits) {
        if (!digits) return '+';

        // +1... is always NANP
        if (digits[0] === '1') {
            return '+1 ' + formatNorthAmerica(digits).replace(/^\+1\s?/, '');
        }

        // Unknown country code mid-type -- show raw, blur will resolve
        return '+' + digits.slice(0, 15);
    }

    /**
     * Blur-time resolution for +XX... international numbers.
     *
     * Walks known country codes from longest to shortest.
     * On match, formats the local portion with the country's mask.
     * Falls back to cleaned digits if no match found.
     *
     * @param  {string} digits  All digits after stripping '+'
     * @returns {string}
     */
    function resolveInternational(digits) {
        if (!digits) return '';

        // NANP is handled by formatNorthAmerica
        if (digits[0] === '1') {
            return '+1 ' + applyDigitMask(
                digits.slice(1, 11), '(###) ###-####'
            );
        }

        // Build sorted list of country codes, longest first
        // so +353 matches before +35
        var codes = [];
        for (var country in phoneFormats) {
            if (phoneFormats.hasOwnProperty(country)) {
                var cc = phoneFormats[country].countryCode;
                if (cc) codes.push({ country: country, cc: cc });
            }
        }
        codes.sort(function (a, b) {
            return b.cc.length - a.cc.length;
        });

        for (var i = 0; i < codes.length; i++) {
            var entry = codes[i];
            if (digits.indexOf(entry.cc) === 0) {
                var local = digits.slice(entry.cc.length);
                var fmt   = phoneFormats[entry.country];
                return '+' + entry.cc + ' '
                    + applyDigitMask(local.slice(0, fmt.digits), fmt.mask);
            }
        }

        // No match -- show +digits cleaned, capped at ITU max
        return '+' + digits.slice(0, 15);
    }

    /**
     * Live-format a phone field in place, preserving cursor position.
     *
     * Cursor math: count digits left of cursor before reformatting,
     * then walk the new formatted string until we've seen that many
     * digits -- place cursor there. Backspacing over ')' or '-'
     * deletes the digit behind it with no fighting.
     *
     * @param {jQuery} $field
     * @param {boolean} isBlur  true = apply final international resolve
     */
    function liveFormatPhone($field, isBlur) {
        var input        = $field[0];
        var rawVal       = $field.val();
        var cursorBefore = input.selectionStart || 0;
        var hasPlus      = rawVal.trimLeft().charAt(0) === '+';

        // Count digits before cursor
        var digitsBeforeCursor = rawVal
            .slice(0, cursorBefore)
            .replace(/\D/g, '').length;

        var digits = rawVal.replace(/\D/g, '');

        if (!digits) {
            $field.val(hasPlus ? '+' : '');
            return;
        }

        var country   = getCountry($field);
        var isNANP    = NORTH_AMERICA.indexOf(country) !== -1;
        var formatted;

        if (hasPlus) {
            formatted = isBlur
                ? resolveInternational(digits)
                : formatPlusPrefix(digits);
        } else if (isNANP) {
            formatted = formatNorthAmerica(digits);
        } else {
            // Non-NANP, no plus: restrict to known digit count, no live mask
            var fmt = phoneFormats[country];
            formatted = fmt
                ? applyDigitMask(digits.slice(0, fmt.digits), fmt.mask)
                : digits.slice(0, 15);

            // On blur for international, do a final mask pass
            if (isBlur && fmt) {
                formatted = applyDigitMask(
                    digits.slice(0, fmt.digits), fmt.mask
                );
            }
        }

        $field.val(formatted);

        // Restore cursor position
        var digitsSeen = 0;
        var newCursor  = 0;

        for (var i = 0; i < formatted.length; i++) {
            if (/\d/.test(formatted[i])) {
                digitsSeen++;
                if (digitsSeen === digitsBeforeCursor) {
                    newCursor = i + 1;
                    break;
                }
            }
            if (digitsSeen < digitsBeforeCursor) {
                newCursor = i + 1;
            }
        }

        if (digitsSeen < digitsBeforeCursor) {
            newCursor = formatted.length;
        }

        input.setSelectionRange(newCursor, newCursor);
    }

    // ── Postal ────────────────────────────────────────────────────

    function cleanPostal($field) {
        var country = getCountry($field);
        var numericOnly = [
            'US','AU','NZ','DE','FR','IT','ES',
            'BE','CH','AT','NO','DK','FI','IN',
            'MX','ZA','SG','AE',
        ];

        if (numericOnly.indexOf(country) !== -1) {
            $field.val($field.val().replace(/[^\d-]/g, '').slice(0, 10));
        } else {
            $field.val(
                $field.val().replace(/[^A-Za-z\d\s-]/g, '').slice(0, 10)
            );
        }
    }

    function formatPostal($field) {
        var country = getCountry($field);
        var fmt     = postalFormats[country];
        var raw     = $field.val().trim();

        if (!raw || !fmt) return;

        if (country === 'US') {
            var digits = raw.replace(/\D+/g, '');
            if (digits.length === 9) {
                $field.val(digits.slice(0, 5) + '-' + digits.slice(5));
            } else if (digits.length === 5) {
                $field.val(digits);
            }
            return;
        }

        $field.val(applyPostalMask(raw, fmt.mask));
    }

    // ── ZIP autofill ──────────────────────────────────────────────

    function findSiblingField($zip, fieldName) {
        var $block = $zip.closest('.address-block__fields');
        if ($block.length) {
            return $block.find(
                '[data-address-field="' + fieldName + '"]'
            ).first();
        }

        var $component = $zip.closest('.address-component');
        if ($component.length) {
            var key    = $zip.data('autosave-key') || '';
            var prefix = key.replace(/_zip$/, '');
            return $component.find(
                '[data-autosave-key="' + prefix + '_' + fieldName + '"]'
            ).first();
        }

        return $();
    }

    function runZipLookup($zip, zip) {
        if (!Locale.ajaxurl || !Locale.nonce) return;

        $.post(Locale.ajaxurl, {
            action: 'tssg_zip_lookup',
            nonce:  Locale.nonce,
            zip:    zip,
        }).done(function (res) {
            if (!res.success || !res.data) return;

            var $city = findSiblingField($zip, 'city');
            if ($city.length && !$city.val() && res.data.city) {
                $city.val(res.data.city);
                $(document).trigger('tssg:force-save', [$city]);
            }

            var $state = findSiblingField($zip, 'state');
            if (!$state.length || $state.val() || !res.data.state) return;

            $state.val(res.data.state);

            var $wrap = $state.closest('.searchable-wrap');
            if ($wrap.length) {
                var label = $state
                    .find('option[value="' + res.data.state + '"]')
                    .text().trim();
                $wrap.find('.searchable-input').val(label);
            }

            $(document).trigger('tssg:force-save', [$state]);
        });
    }

    // ── EIN / TIN ─────────────────────────────────────────────────

    /**
     * Live-format an EIN field: ##-#######
     * Digits only, capped at 9. Dash inserted after digit 2.
     */
    function liveFormatEin($field) {
        var input        = $field[0];
        var rawVal       = $field.val();
        var cursorBefore = input.selectionStart || 0;

        var digitsBeforeCursor = rawVal
            .slice(0, cursorBefore)
            .replace(/\D/g, '').length;

        var digits = rawVal.replace(/\D/g, '').slice(0, 9);

        if (!digits) {
            $field.val('');
            return;
        }

        var formatted = applyDigitMask(digits, '##-#######');

        $field.val(formatted);

        // Restore cursor
        var digitsSeen = 0;
        var newCursor  = 0;

        for (var i = 0; i < formatted.length; i++) {
            if (/\d/.test(formatted[i])) {
                digitsSeen++;
                if (digitsSeen === digitsBeforeCursor) {
                    newCursor = i + 1;
                    break;
                }
            }
            if (digitsSeen < digitsBeforeCursor) {
                newCursor = i + 1;
            }
        }

        if (digitsSeen < digitsBeforeCursor) {
            newCursor = formatted.length;
        }

        input.setSelectionRange(newCursor, newCursor);
    }

    // ── Currency ───────────────────────────────────────────────────

    /**
     * Strip currency formatting to get a raw numeric string.
     * Used by totals JS and before autosave.
     */
    function stripCurrency(val) {
        var parsed = parseCurrency(val);
        return parsed === null ? '' : String(parsed);
    }

    /**
     * Decimal places for the active currency. Zero-decimal codes
     * have no fractional unit, so cents would be fiction.
     */
    function decimalPlaces() {
        return zeroDecimal.indexOf(currentCode) === -1 ? 2 : 0;
    }

    /**
     * Parse a money string to a Number, tolerating any grouping
     * style rather than only the configured one: number inputs,
     * data attributes, and server payloads are always dot-decimal
     * whatever the owner picked. Mirrors FormatUtils::parseAmount.
     * Returns null for empty or unparseable input.
     */
    function parseMoney(val) {
        var normal = normalizeMoney(val);
        if (normal === null) return null;

        var out = parseFloat(normal);
        return isNaN(out) ? null : out;
    }

    /**
     * The money string parseMoney() reads, as a plain dot-decimal
     * string with an optional leading minus and every digit kept,
     * so rounding works on the digits and never on a float. Null for
     * empty or unparseable input.
     */
    function normalizeMoney(val) {
        var raw = String(val === null || val === undefined ? '' : val).trim();
        if (!raw) return null;

        var negative = raw.indexOf('-') !== -1;
        var clean    = raw.replace(/[^0-9.,]/g, '');
        if (!clean) return null;

        var lastDot   = clean.lastIndexOf('.');
        var lastComma = clean.lastIndexOf(',');
        var decimal   = '';

        if (lastDot !== -1 && lastComma !== -1) {
            decimal = lastDot > lastComma ? '.' : ',';
        } else if (lastDot !== -1 || lastComma !== -1) {
            var mark  = lastDot !== -1 ? '.' : ',';
            var at    = clean.lastIndexOf(mark);
            var tail  = clean.length - at - 1;
            var count = clean.split(mark).length - 1;
            var group = count > 1 || (tail === 3 && mark !== decimalSep);
            decimal = group ? '' : mark;
        }

        var number;
        if (!decimal) {
            number = clean.replace(/[^0-9]/g, '');
        } else {
            var parts = clean.split(decimal);
            var frac  = parts.pop().replace(/[^0-9]/g, '');
            var whole = parts.join('').replace(/[^0-9]/g, '') || '0';
            number = whole + '.' + frac;
        }

        if (!/[0-9]/.test(number)) return null;

        return (negative ? '-' : '') + number;
    }

    /**
     * An unsigned dot-decimal string rounded to places, half away
     * from zero, on its digits: 1.005 is 1.01 here, where
     * (1.005).toFixed(2) gives 1.00 because the float is 1.00499...
     * It is the rule CalculationUtils stores by, so the figure a
     * field shows is the figure the server keeps.
     */
    function roundDigits(value, places) {
        var parts = String(value).split('.');
        var whole = (parts[0] || '0').replace(/^0+(?=[0-9])/, '');
        var frac  = parts[1] || '';

        while (frac.length < places) frac += '0';

        var digits = (whole + frac.slice(0, places)).split('');

        if (frac.charAt(places) >= '5') {
            var i = digits.length - 1;
            while (i >= 0 && digits[i] === '9') {
                digits[i] = '0';
                i--;
            }
            if (i < 0) {
                digits.unshift('1');
            } else {
                digits[i] = String(Number(digits[i]) + 1);
            }
        }

        var all = digits.join('');
        var cut = all.length - places;

        return places > 0 ? all.slice(0, cut) + '.' + all.slice(cut) : all;
    }

    /**
     * Any money string rounded to the active currency's places, as a
     * plain dot-decimal string; '' for empty or unparseable input. A
     * result of zero carries no sign, so -0.004 reads 0.00.
     */
    function roundMoney(val) {
        var normal = normalizeMoney(val);
        if (normal === null) return '';

        var negative = normal.charAt(0) === '-';
        var rounded  = roundDigits(negative ? normal.slice(1) : normal, decimalPlaces());

        return negative && /[1-9]/.test(rounded) ? '-' + rounded : rounded;
    }

    /**
     * Group a Number with the active separators. Display only:
     * never write the result into a number input or a data
     * attribute. Mirrors FormatUtils::number.
     */
    function groupNumber(num, decimals) {
        var value = Math.abs(num).toFixed(decimals);
        var parts = value.split('.');
        var whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandsSep);
        var out   = parts.length > 1 ? whole + decimalSep + parts[1] : whole;

        return (num < 0 ? '-' : '') + out;
    }

    /**
     * Symbol plus grouped number, sign leading the symbol:
     * -$1,234.50, not $-1,234.50. Mirrors FormatUtils::currency.
     */
    function signedCurrency(num) {
        var sign   = num < 0 ? '-' : '';
        var number = groupNumber(Math.abs(num), decimalPlaces());
        var sym    = currSymbol.replace(/\s+$/, '');

        if (symbolPosition === 'after')        return sign + number + sym;
        if (symbolPosition === 'after_space')  return sign + number + ' ' + sym;
        if (symbolPosition === 'before_space') return sign + sym + ' ' + number;

        return sign + currSymbol + number;
    }

    /**
     * Format a numeric string with commas and 2 decimals.
     * Returns '' for empty/zero-like values.
     */
    function formatCurrencyDisplay(raw) {
        var rounded = roundMoney(raw);
        if (rounded === '') return '';

        return signedCurrency(parseFloat(rounded));
    }

    /**
     * Live-format a currency field.
     *
     * On input: strips non-numeric, shows symbol prefix, no commas;
     *   a digit past the currency's places rounds the figure half
     *   away from zero rather than falling off, so a pasted 12.349
     *   reads 12.35. Returns true when it rounded.
     * On blur: formats to $1,250.00 with commas, rounded the same way.
     * On focus: strips to raw number for editing.
     */
    function liveFormatCurrency($field, isBlur) {
        var raw = $field.val();

        if (isBlur) {
            $field.val(formatCurrencyDisplay(raw));
            return false;
        }

        // While typing: keep digits, one decimal mark, and one minus,
        // at the front. The mark is whichever the owner's number
        // format uses, so a comma-decimal locale can type 12,50.
        var allowed  = decimalSep === '.' ? /[^\d.\-]/g : /[^\d,\-]/g;
        var stripped = raw.replace(allowed, '');
        var negative = stripped.charAt(0) === '-';
        var clean    = stripped.replace(/-/g, '');

        var parts = clean.split(decimalSep);
        if (parts.length > 2) {
            clean = parts[0] + decimalSep + parts.slice(1).join('');
            parts = clean.split(decimalSep);
        }

        var places  = decimalPlaces();
        var rounded = false;
        if (parts.length === 2 && parts[1].length > places) {
            var digits = roundDigits((parts[0] || '0') + '.' + parts[1], places);
            clean   = decimalSep === '.' ? digits : digits.replace('.', decimalSep);
            rounded = true;
        }

        clean = (negative ? '-' : '') + clean;

        // Live prefix only when the symbol leads. A trailing symbol
        // would sit between the caret and the digits being typed, so
        // suffix formats stay bare until blur resolves them.
        var lead = symbolPosition.indexOf('before') === 0 ? currSymbol : '';
        $field.val(clean ? lead + clean : '');

        return rounded;
    }

    /**
     * Parse a string with currency formatting back to a Number.
     * Empty / invalid input returns 0.
     */
    function parseCurrency(val) {
        return parseMoney(val) || 0;
    }

    /**
     * Format a number for display with the current currency
     * symbol, commas, and two decimal places. Always returns a
     * formatted string (zero -> "$0.00").
     */
    function fmtCurrency(num) {
        return signedCurrency(parseFloat(num) || 0);
    }

    /**
     * Format a percent field's value as "NN.NN%". Mirrors the
     * percent blur handler so a programmatic re-render matches.
     */
    function formatPercentField($field) {
        var num = parseMoney($field.val());
        if (num === null) { $field.val(''); return; }
        $field.val(groupNumber(num, 2) + '%');
    }

    /**
     * Re-render a single field per its data-format, without
     * firing input/blur. Used when a control swaps a field's
     * format (discount percent <-> flat) or the currency changes.
     */
    function formatField($field) {
        var fmt = $field.attr('data-format');
        if (fmt === 'currency') {
            liveFormatCurrency($field, true);
        } else if (fmt === 'percent') {
            formatPercentField($field);
        }
    }

    /**
     * Re-render every currency field with the active symbol.
     * Called after a currency change so visible inputs follow
     * the new override.
     */
    function refreshCurrencyFields() {
        $('[data-format="currency"]').each(function () {
            liveFormatCurrency($(this), true);
        });
        refreshCurrencySymbols();
    }

    /**
     * Repaint standalone symbol chips (the money modals' amount
     * wraps) so they follow a per-document currency override
     * instead of showing whatever was server-rendered on load.
     */
    function refreshCurrencySymbols() {
        $('.tssg-currency-symbol').text(currSymbol);
    }

    // Expose for totals JS and other consumers
    window.TSSGFormat = {
        stripCurrency:          stripCurrency,
        formatCurrency:         formatCurrencyDisplay,
        parseCurrency:          parseCurrency,
        parseMoney:             parseMoney,
        roundMoney:             roundMoney,
        fmtCurrency:            fmtCurrency,
        formatNumber:           groupNumber,
        formatField:            formatField,
        setCurrency:            setCurrency,
        refreshCurrencyFields:  refreshCurrencyFields,
        refreshCurrencySymbols: refreshCurrencySymbols,
        // Functions, not snapshots: setCurrency re-points both.
        currencySymbol:         function () { return currSymbol; },
        currencyCode:           function () { return currentCode; },
    };

    // ── Event listeners ───────────────────────────────────────────

    // Phone: live format on every keystroke
    $(document).on('input', '[data-format="phone"]', function () {
        liveFormatPhone($(this), false);
    });

    // Phone: final resolve pass on blur (international + prefix cleanup)
    $(document).on('blur', '[data-format="phone"]', function () {
        liveFormatPhone($(this), true);
    });

    // Postal
    $(document).on('input', '[data-format="postal"]', function () {
        cleanPostal($(this));
    });

    $(document).on('blur', '[data-format="postal"]', function () {
        var $field  = $(this);
        var country = getCountry($field);

        formatPostal($field);

        if (country !== 'US') return;

        var digits = $field.val().replace(/\D+/g, '');
        if (digits.length === 5) {
            runZipLookup($field, digits);
        }
    });

    // EIN: live format on every keystroke
    $(document).on('input', '[data-format="ein"]', function () {
        liveFormatEin($(this));
    });

    // Currency: on focus, strip to raw number for easy editing.
    // Clear entirely when value is zero so user can type fresh.
    $(document).on('focus', '[data-format="currency"]', function () {
        var raw = stripCurrency($(this).val());
        $(this).val((parseFloat(raw) || 0) === 0 ? '' : raw);
    });

    // Currency: strip non-numeric on input, show $ prefix. A figure
    // that rounded fires input once more: a grid or totals handler
    // bound nearer the field ran before this one and read the digits
    // as typed, so it reads the stored figure on the second pass,
    // which finds nothing left to round.
    $(document).on('input', '[data-format="currency"]', function () {
        if (liveFormatCurrency($(this), false)) {
            $(this).trigger('input');
        }
    });

    // Currency: format on blur ($1,250.00)
    $(document).on('blur', '[data-format="currency"]', function () {
        liveFormatCurrency($(this), true);
    });

    // Percent: strip to raw number on focus
    $(document).on('focus', '[data-format="percent"]', function () {
        var raw = stripCurrency($(this).val());
        $(this).val(raw);
    });

    // Percent: no live formatting on input -- let user type freely
    // Blur handles formatting

    // Percent: format on blur (50.00%)
    $(document).on('blur', '[data-format="percent"]', function () {
        formatPercentField($(this));
    });

    // Page load: format any pre-filled values
    $(function () {
        $('[data-format="phone"]').each(function () {
            liveFormatPhone($(this), true);
        });

        $('[data-format="ein"]').each(function () {
            liveFormatEin($(this));
        });

        $('[data-format="currency"]').each(function () {
            liveFormatCurrency($(this), true);
        });

        refreshCurrencySymbols();

        $('[data-format="percent"]').each(function () {
            var raw = stripCurrency($(this).val());
            if (raw) {
                var num = parseFloat(raw);
                if (!isNaN(num)) $(this).val(num.toFixed(2) + '%');
            }
        });
    });

}(jQuery));
