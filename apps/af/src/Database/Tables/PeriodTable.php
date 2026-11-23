<?php
// src/Database/Tables/PeriodTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A calendar month of the ledger, materialised the first time an
 * entry is posted into it (LEDGER.md 5.1, ERD.md table 9). locked_at
 * and locked_by follow the one lock date; closing_entry_id is set by
 * the year-end close and cleared only by a reopen.
 */
final class PeriodTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'periods'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            starts_on         DATE NOT NULL,
            ends_on           DATE NOT NULL,
            fiscal_year       SMALLINT UNSIGNED NOT NULL,
            locked_at         DATETIME NULL,
            locked_by         BIGINT UNSIGNED NULL,
            closing_entry_id  BIGINT UNSIGNED NULL,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_starts (starts_on),
            INDEX idx_fiscal_year   (fiscal_year)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_period_user',
            'locked_by', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_period_closing',
            'closing_entry_id', JournalEntryTable::tableName(), 'id', 'SET NULL');
    }
}
