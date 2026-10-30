<?php
// src/ImportExport/Writers/CsvExportWriter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Writers;

defined('ABSPATH') || exit;

/**
 * Streaming CSV writer to php://output.
 *
 * UTF-8 with BOM and CRLF line endings so Excel opens the file
 * correctly on every platform. Quoting is hand-rolled RFC 4180 (a
 * cell is quoted only when it holds a quote, a comma or a line break;
 * fputcsv would also quote every cell with a space in it). Every cell
 * passes CellSanitizer. Rows are written to the output stream, not
 * printed: this is a file download, and HTML escaping would corrupt
 * it.
 */
final class CsvExportWriter
{
    /** @var resource|null */
    private $out = null;

    public function begin(string $filename, array $columns): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        $this->write("\xEF\xBB\xBF");

        $this->row($columns, sanitize: false);
    }

    /** @param array<int, ?string> $cells */
    public function row(array $cells, bool $sanitize = true): void
    {
        $out = [];

        foreach ($cells as $cell) {
            $value = $sanitize
                ? CellSanitizer::escape($cell === null ? '' : (string) $cell)
                : (string) $cell;

            if (preg_match('/[",\r\n]/', $value)) {
                $value = '"' . str_replace('"', '""', $value) . '"';
            }

            $out[] = $value;
        }

        $this->write(implode(',', $out) . "\r\n");
    }

    public function finish(): void
    {
        if ($this->out !== null) {
            fclose($this->out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the output stream, not a file
            $this->out = null;
        }
    }

    private function write(string $bytes): void
    {
        if ($this->out === null) {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            $this->out = $out;
        }

        fwrite($this->out, $bytes); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output is the response body, not a file
    }
}
