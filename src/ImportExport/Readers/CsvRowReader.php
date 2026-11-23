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
 * Encoding: the file is read as UTF-8 through Utf8File, which
 * strips a BOM and converts UTF-16 and latin-1 once into a .norm
 * sibling. Delimiter is sniffed from the file's first lines (comma,
 * semicolon, tab), not from its first alone: a report opens on its
 * title lines, and a company's name may hold a semicolon and no
 * comma. CRLF and LF both parse.
 */
final class CsvRowReader implements RowReader
{
    /** How many of the file's first lines the delimiter is read from. */
    private const SNIFF_LINES = 20;

    private string $path;
    private string $delimiter;

    /** @var string[] */
    private array $headers;

    public function __construct(string $path)
    {
        $this->path = Utf8File::path($path);

        $this->delimiter = self::delimiterOf($this->path);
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

    /**
     * The delimiter a file's first lines agree on, outside quotes: the
     * one that parts the most of them into the same number of cells.
     * A list's header line says it alone. A report's first line is a
     * title, which holds no delimiter or one of its own, and the
     * header and the rows under it outvote it. A file of amounts
     * written with a decimal comma holds more commas than
     * semicolons, yet its header holds none, so its lines agree on
     * the semicolon. A tie goes to the delimiter that makes more
     * cells, then to the comma; a file with none is read by commas.
     * Public for a reader that parts the file's lines itself and has
     * to part them as this one does (Books' statement reader).
     */
    public static function delimiterOf(string $path): string
    {
        $perLine = [',' => [], ';' => [], "\t" => []];
        $handle  = fopen($path, 'rb');
        $read    = 0;

        while ($handle !== false && $read < self::SNIFF_LINES && ($line = fgets($handle)) !== false) {
            $read++;
            $counts = [',' => 0, ';' => 0, "\t" => 0];
            $quoted = false;

            foreach (str_split($line) as $char) {
                if ($char === '"') {
                    $quoted = !$quoted;
                } elseif (!$quoted && isset($counts[$char])) {
                    $counts[$char]++;
                }
            }

            foreach ($counts as $delimiter => $count) {
                if ($count > 0) {
                    $perLine[$delimiter][] = $count;
                }
            }
        }
        if ($handle !== false) {
            fclose($handle);
        }

        $best  = ',';
        $lines = 0;
        $cells = 0;

        foreach ($perLine as $delimiter => $counts) {
            if ($counts === []) {
                continue;
            }

            // How many lines share the count most of them have, and
            // that count, the larger where two are as common: the
            // lines of one table part alike.
            $count  = 0;
            $agreed = 0;
            foreach (array_count_values($counts) as $value => $times) {
                if ($times > $agreed || ($times === $agreed && $value > $count)) {
                    $count  = (int) $value;
                    $agreed = (int) $times;
                }
            }

            if ($agreed > $lines || ($agreed === $lines && $count > $cells)) {
                $best  = $delimiter;
                $lines = $agreed;
                $cells = $count;
            }
        }

        return $best;
    }
}
