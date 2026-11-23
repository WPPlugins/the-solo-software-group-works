<?php
// src/Database/Tables/BankStatementTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * One import or one pull for an account (modules/banking.md 3, ERD.md
 * table 24): the file's kind and name, the period and balances the
 * parse carried, how many lines it brought and how many the dedupe
 * index already knew, and who imported it. The file itself is deleted
 * once parsed, so the Statements panel names it from file_name. A
 * statement is written once and never deleted; its lines are the
 * record. file_kind names the spreadsheet kinds beside csv, since a
 * table file arrives as any of the three (the build's settlement,
 * modules/banking.md Status).
 */
final class BankStatementTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bank_statements'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_account_id     BIGINT UNSIGNED NOT NULL,
            import_format_id    BIGINT UNSIGNED NULL,
            file_kind           ENUM('csv','xlsx','ods','ofx','qfx','pdf','api') NOT NULL,
            file_name           VARCHAR(255) NULL,
            period_start        DATE NULL,
            period_end          DATE NULL,
            opening_balance     DECIMAL(14,2) NULL,
            ending_balance      DECIMAL(14,2) NULL,
            line_count          INT UNSIGNED NOT NULL DEFAULT 0,
            duplicate_count     INT UNSIGNED NOT NULL DEFAULT 0,
            imported_by         BIGINT UNSIGNED NULL,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_bank_account (bank_account_id),
            INDEX idx_period       (period_start, period_end)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bank_statement_account',
            'bank_account_id', BankAccountTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_bank_statement_format',
            'import_format_id', ImportFormatTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bank_statement_imported_by',
            'imported_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
