<?php
// src/ImportExport/Move/Fold.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

/**
 * The name a moved row is known by (MOVE.md, The record): trimmed,
 * its runs of white space made one space, in lower case, so "Amy's
 * Bird Sanctuary" and "amy's bird sanctuary" are one customer. The
 * key is the md5 of that, because a source, a list and a name of 255
 * characters would pass the index length older MySQL allows.
 */
final class Fold
{
    public static function name(string $name): string
    {
        $folded = trim((string) preg_replace('/\s+/u', ' ', $name));

        return function_exists('mb_strtolower') ? mb_strtolower($folded, 'UTF-8') : strtolower($folded);
    }

    public static function key(string $name): string
    {
        return md5(self::name($name));
    }

    /** Whether two names are one once folded. */
    public static function same(string $a, string $b): bool
    {
        return self::name($a) === self::name($b);
    }
}
