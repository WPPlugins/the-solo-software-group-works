<?php
// src/Database/Tables/BankMatchTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A split match (modules/banking.md 3, ERD.md table 27): one
 * statement line explained by several journal legs, one deposit
 * covering three payments among them (BANKING.md 8), one row per leg
 * with the share it explains. A one-to-one match sits on the line
 * itself. ReviewService rewrites a line's rows whole on confirm and
 * drops them on undo, so a row is never edited and the table carries
 * no updated_at.
 */
final class BankMatchTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bank_matches'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_line_id    BIGINT UNSIGNED NOT NULL,
            entry_id        BIGINT UNSIGNED NOT NULL,
            journal_line_id BIGINT UNSIGNED NULL,
            amount          DECIMAL(14,2) NOT NULL,
            matched_by      BIGINT UNSIGNED NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_bank_line (bank_line_id),
            INDEX idx_entry     (entry_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bank_match_line',
            'bank_line_id', BankLineTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_bank_match_entry',
            'entry_id', JournalEntryTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_bank_match_matched_by',
            'matched_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
