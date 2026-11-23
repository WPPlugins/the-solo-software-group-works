<?php
// src/Database/Tables/BankLineTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A statement line (modules/banking.md 3, ERD.md table 25): what the
 * bank wrote (posted_on, amount signed with money in positive,
 * description, payee, external_id, balance_after, raw), frozen at
 * import, and the review state beside it. dedupe_key is fitid: plus
 * the source's id when the file carries one, else hash: plus the sha1
 * of account, date, amount and the normalised description, with an
 * ordinal for a line a file repeats; idx_dedupe is what makes a
 * second import of the same statement insert nothing (BANKING.md 5).
 * A one-to-one match sits on the line (match_kind, match_source,
 * match_id); a split match uses bank_matches. journal_entry_id names
 * the entry the line's own posting wrote; rule_id and
 * reconciliation_id are plain, so a deleted rule leaves the line's
 * history and a reopened reconciliation clears the column.
 * confirmed_by and confirmed_at say who confirmed the line and when.
 * A line is never trashed: excluded or reconciled is its end.
 */
final class BankLineTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bank_lines'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_account_id   BIGINT UNSIGNED NOT NULL,
            statement_id      BIGINT UNSIGNED NULL,
            posted_on         DATE NOT NULL,
            amount            DECIMAL(14,2) NOT NULL,
            description       VARCHAR(500) NOT NULL,
            payee             VARCHAR(255) NULL,
            external_id       VARCHAR(255) NULL,
            balance_after     DECIMAL(14,2) NULL,
            raw               JSON NULL,
            dedupe_key        VARCHAR(120) NOT NULL,
            state             ENUM('new','matched','categorised','excluded','reconciled') NOT NULL DEFAULT 'new',
            exclude_reason    VARCHAR(40) NULL,
            match_kind        VARCHAR(20) NULL,
            match_source      VARCHAR(40) NULL,
            match_id          BIGINT UNSIGNED NULL,
            journal_entry_id  BIGINT UNSIGNED NULL,
            rule_id           BIGINT UNSIGNED NULL,
            proposal          JSON NULL,
            reconciliation_id BIGINT UNSIGNED NULL,
            confirmed_by      BIGINT UNSIGNED NULL,
            confirmed_at      DATETIME NULL,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_dedupe  (bank_account_id, dedupe_key),
            INDEX idx_statement      (statement_id),
            INDEX idx_state          (state),
            INDEX idx_posted         (posted_on),
            INDEX idx_match          (match_source, match_id),
            INDEX idx_reconciliation (reconciliation_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bank_line_account',
            'bank_account_id', BankAccountTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_bank_line_statement',
            'statement_id', BankStatementTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bank_line_entry',
            'journal_entry_id', JournalEntryTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bank_line_confirmed_by',
            'confirmed_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
