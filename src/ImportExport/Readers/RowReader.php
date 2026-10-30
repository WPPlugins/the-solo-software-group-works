<?php
// src/ImportExport/Readers/RowReader.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

/**
 * Sequential access to an import source.
 *
 * A row is ['row' => 1-based data-row number, 'cells' => string
 * cells indexed to headers()]. A source-level parse failure for
 * one record (a malformed vCard) is ['row' => n, 'error' =>
 * reason] instead; the service turns it into a hard-fail entry
 * and continues. Fully empty rows are returned as-is and skipped
 * silently by the service so offsets stay stable across chunks.
 */
interface RowReader
{
    /** @return string[] Source column headers. */
    public function headers(): array;

    /** Data row count, header excluded. */
    public function count(): int;

    /**
     * @return array<int, array{row: int, cells?: array<int, string>, error?: string}>
     */
    public function rows(int $offset, int $limit): array;
}
