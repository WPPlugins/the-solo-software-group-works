<?php
// src/ImportExport/ClientImportFields.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport;

defined('ABSPATH') || exit;

use TSSG\Works\Data\Currencies;

/**
 * The single registry for client import and export columns.
 *
 * Defines every canonical field key, its export label (byte-exact
 * round-trip: export headers are these labels, and importing that
 * file auto-maps back), its header synonyms (Google Contacts and
 * Outlook CSVs plus obvious variants), and its import normalizer.
 *
 * Normalizers do import-specific shaping only: enum mapping,
 * yes/no booleans, currency validation, and column-length
 * truncation. Format validity (email shape, phone digit counts,
 * state codes) is enforced by the model field pipeline when the
 * service assigns values, so no second validation path exists.
 */
final class ClientImportFields
{
    /**
     * key => [label, applies (both|commercial), max length].
     * Order here is the export column order.
     */
    private const FIELDS = [
        'type'          => ['Type',          'both',       20],
        'first_name'    => ['First Name',    'both',       100],
        'last_name'     => ['Last Name',     'both',       100],
        'company_name'  => ['Company Name',  'commercial', 255],
        'dba'           => ['DBA',           'commercial', 255],
        'ein_tin'       => ['EIN/TIN',       'commercial', 50],
        'company_type'  => ['Company Type',  'commercial', 20],
        'contact_title' => ['Contact Title', 'commercial', 100],
        'email'         => ['Email',         'both',       255],
        'phone'         => ['Phone',         'both',       50],
        'fax'           => ['Fax',           'both',       50],
        'street'        => ['Street',        'both',       255],
        'street_2'      => ['Street 2',      'both',       255],
        'city'          => ['City',          'both',       100],
        'state'         => ['State',         'both',       100],
        'zip'           => ['Zip',           'both',       20],
        'country'       => ['Country',       'both',       100],
        'status'        => ['Status',        'both',       20],
        'currency'      => ['Currency',      'both',       3],
        'tax_exempt'    => ['Tax Exempt',    'both',       5],
        'notes'         => ['Notes',         'both',       10000],
    ];

    /**
     * Normalized header => canonical key. Seeded with Google
     * Contacts and Outlook CSV export headers plus common
     * variants. Keys are normalize()d forms.
     */
    private const SYNONYMS = [
        // Google Contacts
        'given name'             => 'first_name',
        'family name'            => 'last_name',
        'e mail 1 value'         => 'email',
        'phone 1 value'          => 'phone',
        'organization 1 name'    => 'company_name',
        'organization 1 title'   => 'contact_title',
        'address 1 street'       => 'street',
        'address 1 city'         => 'city',
        'address 1 region'       => 'state',
        'address 1 postal code'  => 'zip',
        'address 1 country'      => 'country',

        // Outlook
        'e mail address'         => 'email',
        'business phone'         => 'phone',
        'mobile phone'           => 'phone',
        'home phone'             => 'phone',
        'business fax'           => 'fax',
        'company'                => 'company_name',
        'job title'              => 'contact_title',
        'business street'        => 'street',
        'business street 2'      => 'street_2',
        'business city'          => 'city',
        'business state'         => 'state',
        'business postal code'   => 'zip',
        'business country region' => 'country',
        'home street'            => 'street',
        'home city'              => 'city',
        'home state'             => 'state',
        'home postal code'       => 'zip',
        'home country region'    => 'country',

        // Common variants
        'name'                   => 'first_name',
        'full name'              => 'first_name',
        'firstname'              => 'first_name',
        'lastname'               => 'last_name',
        'surname'                => 'last_name',
        'e mail'                 => 'email',
        'email address'          => 'email',
        'phone number'           => 'phone',
        'telephone'              => 'phone',
        'mobile'                 => 'phone',
        'cell'                   => 'phone',
        'cell phone'             => 'phone',
        'fax number'             => 'fax',
        'business name'          => 'company_name',
        'organization'           => 'company_name',
        'organisation'           => 'company_name',
        'title'                  => 'contact_title',
        'tax id'                 => 'ein_tin',
        'ein'                    => 'ein_tin',
        'tin'                    => 'ein_tin',
        'address'                => 'street',
        'address 1'              => 'street',
        'street address'         => 'street',
        'address 2'              => 'street_2',
        'apt'                    => 'street_2',
        'suite'                  => 'street_2',
        'town'                   => 'city',
        'province'               => 'state',
        'region'                 => 'state',
        'state province'         => 'state',
        'zip code'               => 'zip',
        'postal code'            => 'zip',
        'postcode'               => 'zip',
        'country region'         => 'country',
        'client type'            => 'type',
        'customer type'          => 'type',
        'note'                   => 'notes',
        'comments'               => 'notes',
        'description'            => 'notes',
    ];

    private const TYPE_MAP = [
        'residential' => 'residential',
        'res'         => 'residential',
        'individual'  => 'residential',
        'person'      => 'residential',
        'personal'    => 'residential',
        'home'        => 'residential',
        'commercial'  => 'commercial',
        'business'    => 'commercial',
        'company'     => 'commercial',
        'corporate'   => 'commercial',
        'b2b'         => 'commercial',
    ];

    private const COMPANY_TYPE_MAP = [
        'llc'                 => 'llc',
        'l l c'               => 'llc',
        'corporation'         => 'corporation',
        'corp'                => 'corporation',
        'inc'                 => 'corporation',
        'incorporated'        => 'corporation',
        'partnership'         => 'partnership',
        'llp'                 => 'partnership',
        'sole'                => 'sole',
        'sole proprietor'     => 'sole',
        'sole proprietorship' => 'sole',
        'government'          => 'government',
        'gov'                 => 'government',
        'other'               => 'other',
    ];

    private const TRUTHY = ['yes', 'y', 'true', '1'];
    private const FALSY  = ['no', 'n', 'false', '0'];

    // -- Registry access ---------------------------------------------------

    /** @return array<string, string> key => label */
    public static function labels(): array
    {
        return array_map(fn ($f) => $f[0], self::FIELDS);
    }

    /** @return array<string, string> keys applying to a type */
    public static function labelsFor(string $type): array
    {
        $out = [];
        foreach (self::FIELDS as $key => [$label, $applies]) {
            if ($applies === 'both' || $type === 'commercial') {
                $out[$key] = $label;
            }
        }
        return $out;
    }

    public static function label(string $key): string
    {
        return self::FIELDS[$key][0] ?? $key;
    }

    public static function has(string $key): bool
    {
        return isset(self::FIELDS[$key]);
    }

    /** Export column order = registry order. */
    public static function keys(): array
    {
        return array_keys(self::FIELDS);
    }

    // -- Auto-mapping --------------------------------------------------------

    /**
     * Suggest a canonical key for a source header, or '' when
     * nothing matches. Exact label match wins (round-trip),
     * then key match, then the synonym table.
     */
    public static function autoMap(string $header): string
    {
        $norm = self::normalizeHeader($header);

        foreach (self::FIELDS as $key => [$label]) {
            if ($norm === self::normalizeHeader($label)) {
                return $key;
            }
        }

        if (isset(self::FIELDS[$norm])) {
            return $norm;
        }

        $underscored = str_replace(' ', '_', $norm);
        if (isset(self::FIELDS[$underscored])) {
            return $underscored;
        }

        return self::SYNONYMS[$norm] ?? '';
    }

    private static function normalizeHeader(string $header): string
    {
        $h = strtolower(trim($header));
        $h = preg_replace('/[^a-z0-9]+/', ' ', $h);

        return trim($h);
    }

    // -- Normalizers ---------------------------------------------------------

    /**
     * Normalize one raw value for its canonical key.
     *
     * @return array{value: ?string, warning: ?string}
     *         value null means the field was dropped.
     */
    public static function normalize(string $key, string $raw): array
    {
        $value = trim($raw);

        if ($value === '') {
            return ['value' => null, 'warning' => null];
        }

        switch ($key) {
            case 'type':
                $mapped = self::TYPE_MAP[strtolower($value)] ?? null;
                return $mapped
                    ? ['value' => $mapped, 'warning' => null]
                    : ['value' => null, 'warning' => 'Unrecognized type "' . $value . '" ignored'];

            case 'company_type':
                $norm   = self::normalizeHeader($value);
                $mapped = self::COMPANY_TYPE_MAP[$norm] ?? null;
                return $mapped
                    ? ['value' => $mapped, 'warning' => null]
                    : ['value' => null, 'warning' => 'Unrecognized company type "' . $value . '" dropped'];

            case 'status':
                $status = strtolower($value);
                if (in_array($status, ['lead', 'active', 'inactive'], true)) {
                    return ['value' => $status, 'warning' => null];
                }
                if ($status === 'archived') {
                    return ['value' => null, 'warning' => 'Status "archived" not importable, default applied'];
                }
                return ['value' => null, 'warning' => 'Unrecognized status "' . $value . '", default applied'];

            case 'currency':
                $code = strtoupper($value);
                if (strlen($code) === 3 && array_key_exists($code, Currencies::all())) {
                    return ['value' => $code, 'warning' => null];
                }
                return ['value' => null, 'warning' => 'Invalid currency "' . $value . '" dropped'];

            case 'tax_exempt':
                $bool = strtolower($value);
                if (in_array($bool, self::TRUTHY, true)) {
                    return ['value' => '1', 'warning' => null];
                }
                if (in_array($bool, self::FALSY, true)) {
                    return ['value' => '0', 'warning' => null];
                }
                return ['value' => null, 'warning' => 'Unrecognized tax exempt value "' . $value . '" dropped'];
        }

        $max = self::FIELDS[$key][2] ?? 255;
        if (mb_strlen($value) > $max) {
            return [
                'value'   => mb_substr($value, 0, $max),
                'warning' => self::label($key) . ' truncated to ' . $max . ' characters',
            ];
        }

        return ['value' => $value, 'warning' => null];
    }
}
