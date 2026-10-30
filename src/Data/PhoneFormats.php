<?php
// src/Data/PhoneFormats.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

/**
 * Phone format rules keyed by ISO 3166-1 alpha-2 country code.
 *
 * mask   - '#' is a digit placeholder; literals are kept as-is
 * digits - expected digit count (excluding country dialing code)
 *
 * Countries not listed receive light cleanup only (no mask applied).
 */
class PhoneFormats
{
    public static function all(): array
    {
        return [
            // North America
            'US' => ['mask' => '(###) ###-####',  'digits' => 10],
            'CA' => ['mask' => '(###) ###-####',  'digits' => 10],
            'MX' => ['mask' => '### ### ####',    'digits' => 10],

            // UK + Ireland
            'GB' => ['mask' => '##### ######',    'digits' => 11],
            'IE' => ['mask' => '### ### ####',    'digits' => 10],

            // Western Europe
            'DE' => ['mask' => '### ########',    'digits' => 11],
            'FR' => ['mask' => '## ## ## ## ##',  'digits' => 10],
            'IT' => ['mask' => '### ### ####',    'digits' => 10],
            'ES' => ['mask' => '### ### ###',     'digits' =>  9],
            'NL' => ['mask' => '## ### ####',     'digits' => 10],
            'BE' => ['mask' => '### ## ## ##',    'digits' => 10],
            'PT' => ['mask' => '### ### ###',     'digits' =>  9],
            'CH' => ['mask' => '## ### ## ##',    'digits' => 10],
            'AT' => ['mask' => '### ######',      'digits' => 10],
            'SE' => ['mask' => '##-### ## ##',    'digits' => 10],
            'NO' => ['mask' => '### ## ###',      'digits' =>  8],
            'DK' => ['mask' => '## ## ## ##',     'digits' =>  8],
            'FI' => ['mask' => '### #######',     'digits' => 10],
            'PL' => ['mask' => '### ### ###',     'digits' =>  9],

            // Oceania
            'AU' => ['mask' => '#### ### ###',    'digits' => 10],
            'NZ' => ['mask' => '### ### ####',    'digits' => 10],

            // Asia-Pacific
            'JP' => ['mask' => '###-####-####',   'digits' => 11],
            'SG' => ['mask' => '#### ####',       'digits' =>  8],
            'HK' => ['mask' => '#### ####',       'digits' =>  8],
            'IN' => ['mask' => '##### #####',     'digits' => 10],
            'PH' => ['mask' => '#### ### ####',   'digits' => 11],

            // Latin America
            'BR' => ['mask' => '(##) #####-####', 'digits' => 11],
            'AR' => ['mask' => '## ####-####',    'digits' => 10],
            'CO' => ['mask' => '### ### ####',    'digits' => 10],

            // Africa + Middle East
            'ZA' => ['mask' => '### ### ####',    'digits' => 10],
            'NG' => ['mask' => '### ### ####',    'digits' => 10],
            'KE' => ['mask' => '### ### ###',     'digits' =>  9],
            'AE' => ['mask' => '## ### ####',     'digits' => 10],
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
