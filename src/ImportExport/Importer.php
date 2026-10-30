<?php
// src/ImportExport/Importer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport;

defined('ABSPATH') || exit;

use TSSG\Works\ImportExport\Readers\RowReader;

/**
 * An importer ImportHandler drives: an app registers one per
 * dataset through importers() (the CRM's client importer), and the
 * handler owns the upload, the run state, the chunk loop and the
 * report while the importer reads rows into records. The shape is
 * the client importer's own, named: the handler asks nothing a
 * second importer could not answer for its own records.
 */
interface Importer
{
    /**
     * A staged file's shape for the mapping step.
     *
     * @return array{headers: string[], row_count: int, samples: string[], automap: string[]}
     */
    public function analyze(string $path, string $ext): array;

    /** A reader over the file, by extension. */
    public function makeReader(string $path, string $ext): RowReader;

    /** Process one time-budgeted chunk of rows against the run state. */
    public function runChunk(string $token, array $state): array;

    /** @return array<string, string> importable field key => label */
    public function fields(): array;

    /** @return list<string> field keys in registry order, which a vCard's columns follow */
    public function fieldKeys(): array;

    public function hasField(string $key): bool;

    /** The field key a source header maps to, or '' when nothing matches. */
    public function autoMap(string $header): string;

    /**
     * A raw cell as a field value.
     *
     * @return array{value: mixed, warning: ?string}
     */
    public function normalize(string $key, string $raw): array;

    /** Queue the welcome for the records a run created; the number queued. */
    public function welcome(array $createdIds): int;

    /** An existing record matching the parsed identity, if any. */
    public function identityMatch(array $fields, int $excludeId): ?array;
}
