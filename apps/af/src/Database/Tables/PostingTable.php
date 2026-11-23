<?php
// src/Database/Tables/PostingTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * One row per revision of one source document, tying it to the
 * journal entry it produced (POSTING.md 4, ERD.md table 8). The
 * unique key on (source_type, source_id, revision) is what makes
 * posting idempotent: the same state claims the row once however
 * often it arrives. revision is the snapshot's sixteen hex
 * characters, or void: and opening: plus them, so the column is
 * wider than the hash. document_date, due_date and reference are
 * copied from the snapshot so aging and display never read a CRM
 * table; a void or payout row copies what its snapshot has.
 */
final class PostingTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'postings'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_type     VARCHAR(40) NOT NULL,
            source_id       BIGINT UNSIGNED NOT NULL,
            revision        VARCHAR(24) NOT NULL,
            journal_id      BIGINT UNSIGNED NULL,
            document_date   DATE NULL,
            due_date        DATE NULL,
            reference       VARCHAR(64) NULL,
            posted_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_source_revision (source_type, source_id, revision),
            INDEX idx_source                 (source_type, source_id),
            INDEX idx_journal                (journal_id),
            INDEX idx_document_date          (document_date),
            INDEX idx_due_date               (due_date)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_posting_journal',
            'journal_id', JournalEntryTable::tableName(), 'id', 'SET NULL');
    }
}
