<?php
// src/Database/Tables/ReconciliationTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A statement closed against its ending balance (modules/banking.md 3
 * and 5, ERD.md table 28): the period end, the balance typed from the
 * statement, the Books balance through that date, the difference
 * (0.00 by the time Finish is allowed) and the carried items' signed
 * total, who closed it and when. Frozen once written; reopened_at and
 * reopened_by are written once by a Works Manager's reopen, which is
 * the row's end. Never trashed, never edited, so there is no
 * updated_at. statement_id names the import that covered the period
 * when one did.
 */
final class ReconciliationTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'reconciliations'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_account_id   BIGINT UNSIGNED NOT NULL,
            statement_id      BIGINT UNSIGNED NULL,
            period_end        DATE NOT NULL,
            statement_balance DECIMAL(14,2) NOT NULL,
            ledger_balance    DECIMAL(14,2) NOT NULL,
            difference        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            uncleared_total   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            closed_by         BIGINT UNSIGNED NULL,
            closed_at         DATETIME NOT NULL,
            reopened_at       DATETIME NULL,
            reopened_by       BIGINT UNSIGNED NULL,
            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_bank_account (bank_account_id),
            INDEX idx_period_end   (period_end)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_reconciliation_account',
            'bank_account_id', BankAccountTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_reconciliation_statement',
            'statement_id', BankStatementTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_reconciliation_closed_by',
            'closed_by', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_reconciliation_reopened_by',
            'reopened_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
