<?php
// src/Utils/FormatUtils.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Data\PhoneFormats;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Shared formatting utilities for display values.
 *
 * Currency, phone, and future format helpers live here.
 * Used by RecordList columns, document rendering, and
 * anywhere a consistent display format is needed.
 */
final class FormatUtils
{
    /**
     * Common currency symbols keyed by ISO 4217 code.
     * Covers the most-used codes; falls back to the
     * code prefix for anything unlisted.
     */
    private const SYMBOLS = [
        'USD' => '$',
        'EUR' => "\xE2\x82\xAC", // €
        'GBP' => "\xC2\xA3",     // £
        'JPY' => "\xC2\xA5",     // ¥
        'CNY' => "\xC2\xA5",     // ¥
        'CAD' => 'CA$',
        'AUD' => 'A$',
        'CHF' => 'CHF ',
        'INR' => "\xE2\x82\xB9", // ₹
        'BRL' => 'R$',
        'MXN' => 'MX$',
        'KRW' => "\xE2\x82\xA9", // ₩
        'ZAR' => 'R',
        'SEK' => 'kr ',
        'NOK' => 'kr ',
        'DKK' => 'kr ',
        'NZD' => 'NZ$',
        'SGD' => 'S$',
        'HKD' => 'HK$',
        'TWD' => 'NT$',
        'PLN' => "z\xC5\x82",    // zł
        'THB' => "\xE0\xB8\xBF", // ฿
        'ILS' => "\xE2\x82\xAA", // ₪
        'PHP' => "\xE2\x82\xB1", // ₱
        'COP' => 'COL$',
        'ARS' => 'AR$',
        'CLP' => 'CLP$',
        'PEN' => 'S/',
        'NGN' => "\xE2\x82\xA6", // ₦
        'EGP' => "E\xC2\xA3",    // E£
        'TRY' => "\xE2\x82\xBA", // ₺
        'RUB' => "\xE2\x82\xBD", // ₽
        'UAH' => "\xE2\x82\xB4", // ₴
        'AED' => 'AED ',
        'SAR' => 'SAR ',
        'QAR' => 'QAR ',
        'KWD' => 'KD ',
        'BHD' => 'BD ',
    ];

    /**
     * Zero-decimal currencies (no fractional units).
     */
    private const ZERO_DECIMAL = [
        'JPY', 'KRW', 'VND', 'CLP', 'ISK',
        'UGX', 'RWF', 'BIF', 'XOF', 'XAF',
    ];

    /**
     * Number grouping styles keyed by the number_format setting.
     * Each entry is [thousands separator, decimal separator].
     */
    private const NUMBER_FORMATS = [
        'comma_dot'   => [',', '.'],
        'dot_comma'   => ['.', ','],
        'space_comma' => [' ', ','],
        'apos_dot'    => ["'", '.'],
        'plain_dot'   => ['',  '.'],
    ];

    private const NUMBER_FORMAT_DEFAULT = 'comma_dot';

    /**
     * Where the symbol sits relative to the number, and whether a
     * space separates them. Keyed by the currency_position setting.
     */
    private const POSITIONS = ['before', 'before_space', 'after', 'after_space'];

    /**
     * Where each style is the norm. Shown beside the sample so the
     * choice is recognisable without decoding separators.
     */
    private const NUMBER_FORMAT_REGIONS = [
        'comma_dot'   => 'US, UK, AU',
        'dot_comma'   => 'DE, ES, IT, BR',
        'space_comma' => 'FR, RU, PL, SE',
        'apos_dot'    => 'CH',
        'plain_dot'   => 'no grouping',
    ];

    private const POSITION_REGIONS = [
        'before'       => 'US, UK',
        'before_space' => 'NL, ZA',
        'after'        => 'rare',
        'after_space'  => 'most of Europe',
    ];

    private const POSITION_DEFAULT = 'before';

    // -- Number format

    /**
     * Active grouping style as [thousands, decimal]. Pass a style
     * key to override the setting (documents rendered for a fixed
     * locale, tests).
     *
     * @return array{0: string, 1: string}
     */
    public static function separators(?string $format = null): array
    {
        $key = $format
            ?: Settings::string(SettingKeys::NUMBER_FORMAT, self::NUMBER_FORMAT_DEFAULT);

        return self::NUMBER_FORMATS[$key]
            ?? self::NUMBER_FORMATS[self::NUMBER_FORMAT_DEFAULT];
    }

    /**
     * Selectable styles with a worked sample, for the settings
     * field. Samples are built from the map so a new style needs
     * no second edit.
     *
     * @return array<string, string>
     */
    public static function numberFormatOptions(): array
    {
        $options = [];

        foreach (self::NUMBER_FORMATS as $key => [$thousands, $decimal]) {
            $options[$key] = '1' . $thousands . '234' . $decimal . '56'
                . '  (' . self::NUMBER_FORMAT_REGIONS[$key] . ')';
        }

        return $options;
    }

    /**
     * Active symbol placement. Pass a value to override the setting.
     */
    public static function currencyPosition(?string $position = null): string
    {
        $key = $position
            ?: Settings::string(SettingKeys::CURRENCY_POSITION, self::POSITION_DEFAULT);

        return in_array($key, self::POSITIONS, true) ? $key : self::POSITION_DEFAULT;
    }

    /**
     * Selectable placements with a worked sample, for the settings
     * field. Built from the map so a new placement needs no second
     * edit. Samples use the active currency and number format so the
     * choice reads in the owner's own money.
     *
     * @return array<string, string>
     */
    public static function currencyPositionOptions(): array
    {
        $options = [];

        foreach (self::POSITIONS as $key) {
            $options[$key] = self::currency(1234.56, null, $key)
                . '  (' . self::POSITION_REGIONS[$key] . ')';
        }

        return $options;
    }

    /**
     * Format a bare number with the active grouping style.
     * Display only: never feed the result to a number input,
     * a data attribute, or an export column.
     */
    public static function number(
        float|string|null $value,
        int $decimals = 2,
        ?string $format = null
    ): string {
        [$thousands, $decimal] = self::separators($format);

        return number_format((float) ($value ?? 0), $decimals, $decimal, $thousands);
    }

    /**
     * Parse a money string to a float, tolerating any grouping
     * style rather than only the configured one: machine values
     * (number inputs, data attributes, imports, the API) always
     * arrive dot-decimal regardless of what the owner picked, so
     * a setting-only parse would corrupt them.
     *
     * With both separators present the last one is the decimal
     * mark. With one, three trailing digits mean grouping unless
     * that character is the configured decimal mark.
     *
     * Returns null for empty or unparseable input so callers can
     * tell "no value" from zero.
     */
    public static function parseAmount(
        mixed $value,
        ?string $format = null
    ): ?float {
        if (is_float($value) || is_int($value)) {
            return round((float) $value, 2);
        }

        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        $negative = str_contains($raw, '-');

        // Spaces and apostrophes only ever group.
        $clean = preg_replace('/[^0-9.,]/', '', $raw);
        if ($clean === '' || $clean === null) {
            return null;
        }

        [, $configuredDecimal] = self::separators($format);

        $lastDot   = strrpos($clean, '.');
        $lastComma = strrpos($clean, ',');

        if ($lastDot !== false && $lastComma !== false) {
            $decimal = $lastDot > $lastComma ? '.' : ',';
        } elseif ($lastDot !== false || $lastComma !== false) {
            $mark  = $lastDot !== false ? '.' : ',';
            $tail  = strlen($clean) - strrpos($clean, $mark) - 1;
            $group = substr_count($clean, $mark) > 1
                  || ($tail === 3 && $mark !== $configuredDecimal);
            $decimal = $group ? '' : $mark;
        } else {
            $decimal = '';
        }

        if ($decimal === '') {
            $number = preg_replace('/[^0-9]/', '', $clean);
        } else {
            $parts   = explode($decimal, $clean);
            $frac    = preg_replace('/[^0-9]/', '', array_pop($parts));
            $whole   = preg_replace('/[^0-9]/', '', implode('', $parts));
            $number  = ($whole === '' ? '0' : $whole) . '.' . $frac;
        }

        if ($number === '' || !is_numeric($number)) {
            return null;
        }

        $result = round((float) $number, 2);

        return $negative ? -$result : $result;
    }

    // -- Currency

    /**
     * Format a monetary amount for display.
     *
     * Uses the CRM currency setting when no code is given.
     * Symbol plus a number in the active grouping style
     * (e.g. "$1,250.00" or "1.250,00" with a euro symbol).
     *
     * @param float|string|null $amount       Raw numeric value
     * @param string|null       $currencyCode ISO 4217 code, or null for settings default
     */
    public static function currency(
        float|string|null $amount,
        ?string $currencyCode = null,
        ?string $position = null
    ): string {
        $value = (float) ($amount ?? 0);
        $code  = strtoupper(
            $currencyCode
                ?: Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD')
        );

        $decimals = in_array($code, self::ZERO_DECIMAL, true) ? 0 : 2;
        $symbol   = self::SYMBOLS[$code] ?? ($code . ' ');

        // Sign leads the whole amount: -$1,234.50, not $-1,234.50,
        // and -1.234,50 EUR rather than 1.234,50 -EUR.
        $sign   = $value < 0 ? '-' : '';
        $number = self::number(abs($value), $decimals);

        // Codes with no glyph already carry their own trailing space
        // (e.g. "AED "), so a suffix placement trims it back off.
        return match (self::currencyPosition($position)) {
            'after'       => $sign . $number . rtrim($symbol),
            'after_space' => $sign . $number . ' ' . rtrim($symbol),
            'before_space' => $sign . rtrim($symbol) . ' ' . $number,
            default       => $sign . $symbol . $number,
        };
    }

    /**
     * Get just the symbol for a currency code.
     */
    public static function currencySymbol(?string $code = null): string
    {
        $code = strtoupper(
            $code ?: Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD')
        );

        return self::SYMBOLS[$code] ?? ($code . ' ');
    }

    /**
     * Symbol map keyed by ISO 4217 code. Exposed so the client
     * formatter can swap symbols on a per-document currency
     * change without a round trip.
     *
     * @return array<string, string>
     */
    public static function currencySymbols(): array
    {
        return self::SYMBOLS;
    }

    /**
     * Codes that render without fractional units.
     *
     * @return array<int, string>
     */
    public static function zeroDecimalCurrencies(): array
    {
        return self::ZERO_DECIMAL;
    }

    // -- Phone

    /**
     * Format a phone number for display.
     *
     * Handles the common US format and passes through
     * international numbers with minimal formatting.
     *
     * @param string|null $phone Raw phone string
     */
    public static function phone(?string $phone, ?string $country = null): string
    {
        if (empty($phone)) {
            return '';
        }

        // Strip to digits only
        $digits = preg_replace('/\D/', '', $phone);

        // Country-specific mask when the digit count matches
        if ($country !== null) {
            $format = PhoneFormats::get($country);
            if ($format && strlen($digits) === (int) $format['digits']) {
                return self::applyDigitMask($digits, (string) $format['mask']);
            }
        }

        // US/CA: 10 or 11 digits (with leading 1)
        if (strlen($digits) === 10) {
            return sprintf(
                '(%s) %s-%s',
                substr($digits, 0, 3),
                substr($digits, 3, 3),
                substr($digits, 6)
            );
        }

        if (strlen($digits) === 11 && $digits[0] === '1') {
            return sprintf(
                '+1 (%s) %s-%s',
                substr($digits, 1, 3),
                substr($digits, 4, 3),
                substr($digits, 7)
            );
        }

        // International: prefix with + if not already
        if (strlen($digits) > 6) {
            $prefix = str_starts_with($phone, '+') ? '+' : '+';
            return $prefix . $digits;
        }

        // Short or unrecognized: return as-is
        return $phone;
    }

    /**
     * Fill a PhoneFormats mask, where '#' consumes one digit and
     * literals pass through. Digit count is verified by the
     * caller.
     */
    private static function applyDigitMask(string $digits, string $mask): string
    {
        $out = '';
        $i   = 0;

        for ($m = 0, $len = strlen($mask); $m < $len; $m++) {
            if ($mask[$m] === '#') {
                $out .= isset($digits[$i]) ? $digits[$i] : '';
                $i++;
            } else {
                $out .= $mask[$m];
            }
        }

        return $out;
    }

    // -- Date

    /**
     * Format a date string for display.
     *
     * @param string|null $date   Raw date/datetime string
     * @param string      $format PHP gmdate() format, default "M j, Y"
     */
    public static function date(?string $date, string $format = 'M j, Y'): string
    {
        if (empty($date) || strtotime($date) === false) {
            return '';
        }

        return gmdate($format, strtotime($date));
    }

    /**
     * Format a clock time for display. Accepts a raw HH:MM (or any
     * strtotime-parseable time) and returns localized output such
     * as "2:30 PM". Empty input yields an empty string; unparseable
     * input is returned unchanged.
     *
     * @param string|null $time   Raw time string
     * @param string      $format PHP gmdate() format, default "g:i A"
     */
    public static function time(?string $time, string $format = 'g:i A'): string
    {
        $value = trim((string) ($time ?? ''));
        if ($value === '') {
            return '';
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return $value;
        }

        return date_i18n($format, $ts);
    }

    /**
     * Human duration from a decimal hour count.
     *
     * Examples: 0.5 = "30 min", 1 = "1 hr", 1.5 = "1 hr 30 min",
     * 2 = "2 hrs". Zero or negative yields an empty string, so an
     * unset duration prints nothing.
     */
    public static function duration(?float $hours): string
    {
        if ($hours === null || $hours <= 0) {
            return '';
        }

        $totalMinutes = (int) round($hours * 60);
        $wholeHours   = intdiv($totalMinutes, 60);
        $minutes      = $totalMinutes % 60;

        $parts = [];
        if ($wholeHours > 0) {
            $parts[] = $wholeHours . ($wholeHours === 1 ? ' hr' : ' hrs');
        }
        if ($minutes > 0) {
            $parts[] = $minutes . ' min';
        }

        return implode(' ', $parts);
    }

    /**
     * Convert an integer to its ordinal string.
     *
     * Examples: 1 = "1st", 2 = "2nd", 3 = "3rd", 11 = "11th"
     */
    public static function ordinal(int $number): string
    {
        $suffix = match (true) {
            in_array($number % 100, [11, 12, 13]) => 'th',
            $number % 10 === 1                     => 'st',
            $number % 10 === 2                     => 'nd',
            $number % 10 === 3                     => 'rd',
            default                                => 'th',
        };

        return $number . $suffix;
    }

    /**
     * Map a mime type to its dashicon class for file type display.
     */
    public static function fileIcon(string $mimeType): string
    {
        return match (true) {
            str_contains($mimeType, 'pdf')          => 'dashicons-pdf',
            str_contains($mimeType, 'word')          => 'dashicons-media-document',
            str_contains($mimeType, 'spreadsheet')   => 'dashicons-media-spreadsheet',
            str_contains($mimeType, 'excel')         => 'dashicons-media-spreadsheet',
            str_contains($mimeType, 'presentation')  => 'dashicons-media-interactive',
            str_contains($mimeType, 'powerpoint')    => 'dashicons-media-interactive',
            str_contains($mimeType, 'text/')         => 'dashicons-media-text',
            str_contains($mimeType, 'zip')           => 'dashicons-media-archive',
            str_contains($mimeType, 'compressed')    => 'dashicons-media-archive',
            default                                   => 'dashicons-media-default',
        };
    }
}
