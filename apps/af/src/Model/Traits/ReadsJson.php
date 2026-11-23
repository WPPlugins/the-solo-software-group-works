<?php
// src/Model/Traits/ReadsJson.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model\Traits;

defined('ABSPATH') || exit;

/**
 * The two field types the Banking models declare beyond the base
 * map (modules/banking.md 3): json, a column that holds a structure
 * (a format's mapping, a line's raw cells and its proposal, a
 * source's settings), written as the JSON string of the array it was
 * given and read back as an array once; and url, the bank's sign-in
 * page, held to http or https through esc_url_raw() so Open bank
 * sign-in never opens anything else. Every other type is the base's.
 */
trait ReadsJson
{
    protected function sanitizeByType(string $type, mixed $value): mixed
    {
        return match ($type) {
            'json' => self::jsonString($value),
            'url'  => self::urlString($value),
            default => parent::sanitizeByType($type, $value),
        };
    }

    /** The stored JSON of a field as an array, [] while the column is empty or holds something that is not an object or a list. */
    protected function jsonOf(string $field): array
    {
        $raw = $this->attributes[$field] ?? null;
        if (is_array($raw)) {
            return $raw;
        }

        $raw = trim((string) ($raw ?? ''));
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function jsonString(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (is_array($value)) {
            return wp_json_encode($value);
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? wp_json_encode($decoded) : null;
    }

    private static function urlString(mixed $value): ?string
    {
        $url = esc_url_raw(trim((string) ($value ?? '')), ['http', 'https']);

        return $url === '' ? null : $url;
    }
}
