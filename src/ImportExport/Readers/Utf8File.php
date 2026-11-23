<?php
// src/ImportExport/Readers/Utf8File.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

/**
 * A text file as UTF-8, for the readers that walk one line by line.
 *
 * A UTF-8 BOM is stripped; UTF-16 LE and BE are detected by their
 * BOM and converted (Outlook exports these); anything that fails a
 * UTF-8 check is read as latin-1, which is what QuickBooks Desktop
 * writes an IIF file in. The conversion is written once, to a .norm
 * sibling in the same protected directory, and read from there on
 * every chunk; finalize and the cleanup task delete it with the
 * staged file.
 */
final class Utf8File
{
    /** The file itself when it is clean already, else its converted .norm sibling. */
    public static function path(string $path): string
    {
        $norm = $path . '.norm';
        if (file_exists($norm)) {
            return $norm;
        }

        $raw = (string) file_get_contents($path);

        if (str_starts_with($raw, "\xFF\xFE")) {
            $converted = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($raw, "\xFE\xFF")) {
            $converted = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $converted = substr($raw, 3);
        } elseif (!mb_check_encoding($raw, 'UTF-8')) {
            $converted = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        } else {
            return $path;
        }

        file_put_contents($norm, $converted);

        return $norm;
    }
}
