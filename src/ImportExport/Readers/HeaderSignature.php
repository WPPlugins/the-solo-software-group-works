<?php
// src/ImportExport/Readers/HeaderSignature.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

/**
 * The hash a table file's shape is known by: the sha1 of the
 * normalised header row (lowercase, one space, trimmed), the column
 * count and the delimiter, so the same export maps once and a file
 * in another column order is another shape. One implementation
 * names a header row for a bank statement's layout (the Books
 * repo's BANKING.md 4) and for a move's (MOVE.md, Layouts).
 */
final class HeaderSignature
{
    /**
     * @param list<string> $headers
     */
    public static function of(array $headers, int $columnCount, string $delimiter): string
    {
        $cells = [];
        foreach ($headers as $header) {
            $cells[] = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $header))));
        }

        return sha1(implode('|', $cells) . '|' . $columnCount . '|' . $delimiter);
    }
}
