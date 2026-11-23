<?php
// src/Database/Tables/ExpenseLineTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * An expense's split by category account (ERD.md table 18): a
 * single-category expense has one line, and the editor shows the
 * split only when Split is pressed. The account is a plain column, as
 * on bill_lines, and deleted_at is core's line-item machinery's, so a
 * removed line comes back on undo; the lines go with their expense.
 */
final class ExpenseLineTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'expense_lines'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            expense_id    BIGINT UNSIGNED NOT NULL,
            account_id    BIGINT UNSIGNED NOT NULL,
            description   VARCHAR(255) NULL,
            amount        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            sort_order    INT NOT NULL DEFAULT 0,

            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at    DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_expense (expense_id),
            INDEX idx_account (account_id),
            INDEX idx_deleted (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_expense_line_expense',
            'expense_id', ExpenseTable::tableName(), 'id', 'CASCADE');
    }
}
