<?php
// src/Database/Tables/ItemAccountTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A Library item and the accounts it posts to (modules/reports.md 3,
 * ERD.md table 30). The item is the CRM's, held by reference with no
 * key across apps; a row exists only while a person has picked an
 * account for the item, so an item with no row posts to the default
 * income account as a typed line does. income_account_id is what an
 * invoice line picked from the item credits. expense_account_id is
 * declared for the day a bill or expense line names an item and has
 * no screen. An archived account keeps its row and the poster falls
 * back to the default; a deleted one clears the column.
 */
final class ItemAccountTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'item_accounts'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            item_ref            BIGINT UNSIGNED NOT NULL,
            income_account_id   BIGINT UNSIGNED NULL,
            expense_account_id  BIGINT UNSIGNED NULL,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_item (item_ref),
            INDEX idx_income      (income_account_id),
            INDEX idx_expense     (expense_account_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_item_account_income',
            'income_account_id', AccountTable::tableName(), 'id', 'SET NULL');
        static::addFk($wpdb, $table, 'fk_af_item_account_expense',
            'expense_account_id', AccountTable::tableName(), 'id', 'SET NULL');
    }
}
