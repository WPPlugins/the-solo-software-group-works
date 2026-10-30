<?php
// src/ImportExport/Readers/XlsxRowReader.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

use DateTimeInterface;
use TSSG\Works\Vendor\OpenSpout\Reader\ODS\Reader as OdsReader;
use TSSG\Works\Vendor\OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Streaming spreadsheet reader for .xlsx and .ods via openspout.
 * First sheet only; forward-only iteration, so offsets are
 * honored by skipping. Date cells export as ISO Y-m-d.
 *
 * openspout needs the zip and xmlreader extensions. available()
 * gates every entry point (stage rejection, hidden format
 * options) so a host without zip degrades to CSV instead of
 * fataling; CSV and vCard work unconditionally everywhere.
 */
final class XlsxRowReader implements RowReader
{
    private string $path;
    private string $ext;

    /** @var string[] */
    private array $headers;

    public function __construct(string $path, string $ext)
    {
        if (!self::available()) {
            throw new RuntimeException(
                'This server cannot read spreadsheet files (PHP zip extension missing). Save the file as CSV and try again.'
            );
        }

        $this->path = $path;
        $this->ext  = strtolower($ext) === 'ods' ? 'ods' : 'xlsx';

        $this->headers = $this->readHeaders();
    }

    public static function available(): bool
    {
        return extension_loaded('zip') && extension_loaded('xmlreader');
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function count(): int
    {
        $count = 0;
        $this->eachDataRow(function () use (&$count) {
            $count++;
            return true;
        });

        return $count;
    }

    public function rows(int $offset, int $limit): array
    {
        $rows  = [];
        $index = 0;

        $this->eachDataRow(function (array $cells, int $rowNum) use (&$rows, &$index, $offset, $limit) {
            if ($index++ < $offset) {
                return true;
            }

            $rows[] = ['row' => $rowNum, 'cells' => $cells];

            return count($rows) < $limit;
        });

        return $rows;
    }

    // -- Internals -----------------------------------------------------------

    private function readHeaders(): array
    {
        $headers = [];
        $this->eachRow(function (array $cells) use (&$headers) {
            $headers = $cells;
            return false;
        });

        if (empty($headers)) {
            throw new RuntimeException('The file has no header row.');
        }

        return $headers;
    }

    /**
     * Iterate data rows (header skipped). Callback receives
     * (cells, 1-based data row number); returning false stops.
     */
    private function eachDataRow(callable $callback): void
    {
        $dataRow = 0;
        $this->eachRow(function (array $cells, int $sheetRow) use (&$dataRow, $callback) {
            if ($sheetRow === 1) {
                return true;
            }

            $dataRow++;

            return $callback($cells, $dataRow);
        });
    }

    /** Iterate every row of the first sheet, always closing. */
    private function eachRow(callable $callback): void
    {
        $reader = $this->ext === 'ods' ? new OdsReader() : new XlsxReader();
        $reader->open($this->path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $rowNum = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $rowNum++;

                    $cells = array_map(
                        [$this, 'cellToString'],
                        $row->toArray()
                    );

                    if ($callback($cells, $rowNum) === false) {
                        return;
                    }
                }
                return;
            }
        } finally {
            $reader->close();
        }
    }

    private function cellToString(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return trim((string) $value);
    }
}
