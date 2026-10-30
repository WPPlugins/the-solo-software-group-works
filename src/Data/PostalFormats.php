<?php
// src/Data/PostalFormats.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

/**
 * Postal code format rules keyed by ISO 3166-1 alpha-2 country code.
 *
 * mask    - '#' = digit, 'A' = letter, literals kept as-is.
 *           'mixed' = complex format, skip masking (uppercase + trim only).
 * pattern - JS-compatible regex string (no delimiters) for validation hints.
 * hint    - placeholder example shown in the input field.
 *
 * Countries not listed get trim + uppercase only.
 */
class PostalFormats
{
    public static function all(): array
    {
        return [
            // North America
            'US' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}(-\d{4})?$',
                'hint'    => '10001',
            ],
            'CA' => [
                'mask'    => 'A#A #A#',
                'pattern' => '^[A-Z]\d[A-Z] \d[A-Z]\d$',
                'hint'    => 'K1A 0A9',
            ],
            'MX' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '06600',
            ],

            // UK + Ireland
            'GB' => [
                'mask'    => 'mixed',
                'pattern' => '^[A-Z]{1,2}\d[A-Z\d]? \d[A-Z]{2}$',
                'hint'    => 'SW1A 2AA',
            ],
            'IE' => [
                'mask'    => 'mixed',
                'pattern' => '^[A-Z]\d{2} [A-Z\d]{4}$',
                'hint'    => 'D02 AF30',
            ],

            // Western Europe
            'DE' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '10115',
            ],
            'FR' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '75001',
            ],
            'IT' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '00100',
            ],
            'ES' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '28001',
            ],
            'NL' => [
                'mask'    => '#### AA',
                'pattern' => '^\d{4} [A-Z]{2}$',
                'hint'    => '1234 AB',
            ],
            'BE' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '1000',
            ],
            'CH' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '8001',
            ],
            'AT' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '1010',
            ],
            'SE' => [
                'mask'    => '### ##',
                'pattern' => '^\d{3} \d{2}$',
                'hint'    => '113 51',
            ],
            'NO' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '0150',
            ],
            'DK' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '1050',
            ],
            'FI' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '00100',
            ],
            'PL' => [
                'mask'    => '##-###',
                'pattern' => '^\d{2}-\d{3}$',
                'hint'    => '00-001',
            ],
            'PT' => [
                'mask'    => '####-###',
                'pattern' => '^\d{4}-\d{3}$',
                'hint'    => '1000-001',
            ],

            // Oceania
            'AU' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '2000',
            ],
            'NZ' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '6011',
            ],

            // Asia-Pacific
            'JP' => [
                'mask'    => '###-####',
                'pattern' => '^\d{3}-\d{4}$',
                'hint'    => '100-0001',
            ],
            'IN' => [
                'mask'    => '######',
                'pattern' => '^\d{6}$',
                'hint'    => '110001',
            ],
            'SG' => [
                'mask'    => '######',
                'pattern' => '^\d{6}$',
                'hint'    => '049317',
            ],

            // Latin America
            'BR' => [
                'mask'    => '#####-###',
                'pattern' => '^\d{5}-\d{3}$',
                'hint'    => '01310-100',
            ],
            'AR' => [
                'mask'    => 'mixed',
                'pattern' => '^[A-Z]\d{4}[A-Z]{3}$',
                'hint'    => 'C1425BHR',
            ],

            // Africa + Middle East
            'ZA' => [
                'mask'    => '####',
                'pattern' => '^\d{4}$',
                'hint'    => '0028',
            ],
            'AE' => [
                'mask'    => '#####',
                'pattern' => '^\d{5}$',
                'hint'    => '00000',
            ],
        ];
    }

    /**
     * Get the format for a country code, or null if not listed.
     *
     * @param string $countryCode  ISO 3166-1 alpha-2
     */
    public static function get(string $countryCode): ?array
    {
        return self::all()[strtoupper($countryCode)] ?? null;
    }
}
