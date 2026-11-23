<?php
// src/Database/Tables/JournalEntryTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A dated, balanced set of lines (LEDGER.md 3.1, ERD.md table 6).
 * Immutable: no updated_at, deleted_at or draft, because nothing
 * updates or deletes an entry; a correction is a reversal, which
 * points back through reverses_id. original_date keeps the intended
 * date of an entry the lock date moved to the first open day.
 */
final class JournalEntryTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'journal_entries'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference       VARCHAR(20) NOT NULL,
            entry_date      DATE NOT NULL,
            original_date   DATE NULL,
            kind            ENUM('posting','reversal','manual','opening','closing') NOT NULL,
            memo            VARCHAR(255) NULL,
            reverses_id     BIGINT UNSIGNED NULL,
            currency        CHAR(3) NOT NULL,
            exchange_rate   DECIMAL(18,8) NULL,
            created_by      BIGINT UNSIGNED NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference (reference),
            INDEX idx_entry_date       (entry_date),
            INDEX idx_kind             (kind),
            INDEX idx_reverses         (reverses_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_journal_entry_reverses',
            'reverses_id', static::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_journal_entry_user',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
