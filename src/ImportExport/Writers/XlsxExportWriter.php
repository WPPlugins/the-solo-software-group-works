<?php
// src/ImportExport/Writers/XlsxExportWriter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Writers;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\OpenSpout\Common\Entity\Row;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Options;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Streaming XLSX writer to the browser via openspout.
 *
 * Same extension requirements as the reader; available() gates
 * the format option in both export modals and the handler
 * refuses xlsx when the host lacks zip, so nothing here can
 * fatal on a degraded server. Every cell passes CellSanitizer.
 *
 * Column widths: openspout emits the cols fragment when the
 * worksheet finalizes, so per-column content length is tracked
 * while streaming and the widths (content plus padding, clamped
 * so Notes cannot blow out the sheet) are set just before close.
 */
final class XlsxExportWriter
{
    private const WIDTH_PADDING = 2;
    private const WIDTH_MIN     = 10;
    private const WIDTH_MAX     = 60;

    private Writer $writer;
    private Options $options;

    /** @var array<int, int> zero-based column index => max content chars */
    private array $widths = [];

    public static function available(): bool
    {
        return extension_loaded('zip') && extension_loaded('xmlreader');
    }

    public function begin(string $filename, array $columns): void
    {
        if (!self::available()) {
            throw new RuntimeException(
                'This server cannot produce Excel files (PHP zip extension missing). Export as CSV instead.'
            );
        }

        $this->options = new Options();
        $this->writer  = new Writer($this->options);
        $this->writer->openToBrowser($filename);

        $this->trackWidths($columns);
        $this->writer->addRow(Row::fromValues($columns));
    }

    /** @param array<int, ?string> $cells */
    public function row(array $cells): void
    {
        $values = array_map(
            fn ($cell) => CellSanitizer::escape($cell === null ? '' : (string) $cell),
            $cells
        );

        $this->trackWidths($values);
        $this->writer->addRow(Row::fromValues($values));
    }

    public function finish(): void
    {
        // Excel widths are default-font character units; openspout
        // columns are 1-indexed.
        foreach ($this->widths as $index => $chars) {
            $this->options->setColumnWidth(
                (float) min(max($chars + self::WIDTH_PADDING, self::WIDTH_MIN), self::WIDTH_MAX),
                $index + 1
            );
        }

        $this->writer->close();
    }

    /** @param array<int, string> $cells */
    private function trackWidths(array $cells): void
    {
        foreach (array_values($cells) as $index => $cell) {
            $length = mb_strlen((string) $cell);

            if ($length > ($this->widths[$index] ?? 0)) {
                $this->widths[$index] = $length;
            }
        }
    }
}
