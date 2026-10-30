<?php
// src/ImportExport/Readers/CsvRowReader.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the
// reader walks a CSV one row at a time so a large import never sits
// in memory; WP_Filesystem offers no row reader.

use RuntimeException;

/**
 * Streaming CSV reader.
 *
 * Encoding: UTF-8 BOM stripped; UTF-16 LE/BE detected by BOM and
 * converted (Outlook exports these); anything failing a UTF-8
 * check falls back latin-1 -> UTF-8. Conversion writes a .norm
 * sibling once in the same protected directory and reads from it
 * on every chunk; finalize and the cleanup task delete it with
 * the staged file. Delimiter is sniffed from the header line
 * (comma, semicolon, tab). CRLF and LF both parse.
 */
final class CsvRowReader implements RowReader
{
    private string $path;
    private string $delimiter;

    /** @var string[] */
    private array $headers;

    public function __construct(string $path)
    {
        $this->path = $this->normalizedPath($path);

        $handle = $this->open();
        $line   = fgets($handle) ?: '';
        fclose($handle);

        $this->delimiter = $this->sniffDelimiter($line);
        $this->headers   = $this->readHeaderRow();
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function count(): int
    {
        $handle = $this->open();
        fgetcsv($handle, 0, $this->delimiter, '"', '\\');

        $count = 0;
        while (fgetcsv($handle, 0, $this->delimiter, '"', '\\') !== false) {
            $count++;
        }
        fclose($handle);

        return $count;
    }

    public function rows(int $offset, int $limit): array
    {
        $handle = $this->open();
        fgetcsv($handle, 0, $this->delimiter, '"', '\\');

        for ($i = 0; $i < $offset; $i++) {
            if (fgetcsv($handle, 0, $this->delimiter, '"', '\\') === false) {
                fclose($handle);
                return [];
            }
        }

        $rows = [];
        for ($i = 0; $i < $limit; $i++) {
            $cells = fgetcsv($handle, 0, $this->delimiter, '"', '\\');
            if ($cells === false) {
                break;
            }

            $rows[] = [
                'row'   => $offset + $i + 1,
                'cells' => array_map(fn ($c) => trim((string) $c), $cells),
            ];
        }
        fclose($handle);

        return $rows;
    }

    // -- Internals -----------------------------------------------------------

    /** @return resource */
    private function open()
    {
        $handle = fopen($this->path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Could not open the import file.');
        }
        return $handle;
    }

    private function readHeaderRow(): array
    {
        $handle = $this->open();
        $cells  = fgetcsv($handle, 0, $this->delimiter, '"', '\\');
        fclose($handle);

        if (!is_array($cells)) {
            throw new RuntimeException('The file has no header row.');
        }

        return array_map(fn ($c) => trim((string) $c), $cells);
    }

    private function sniffDelimiter(string $headerLine): string
    {
        $counts = [
            ','  => substr_count($headerLine, ','),
            ';'  => substr_count($headerLine, ';'),
            "\t" => substr_count($headerLine, "\t"),
        ];
        arsort($counts);

        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    /**
     * Return a UTF-8 path for the source: the file itself when it
     * is already clean, otherwise a converted .norm sibling
     * (created once, reused across chunks).
     */
    private function normalizedPath(string $path): string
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
