<?php
// src/Database/Tables/BillPaymentAllocationTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * How much of one payment settles which bill, or which expense a team
 * member fronted (modules/expenses.md 3 and 5, Staff reimbursement;
 * ERD.md table 14). Exactly one of bill_id and expense_id is set.
 * BillService rewrites a payment's allocations whole, so a row is never
 * edited and the table carries no updated_at. The key to expenses is
 * ExpenseTable's to add, since expenses is created later in ERD.md's
 * order and addFk() takes the table it keys.
 */
final class BillPaymentAllocationTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bill_payment_allocations'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            payment_id    BIGINT UNSIGNED NOT NULL,
            bill_id       BIGINT UNSIGNED NULL,
            expense_id    BIGINT UNSIGNED NULL,
            amount        DECIMAL(14,2) NOT NULL,
            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_payment_bill    (payment_id, bill_id),
            UNIQUE INDEX idx_payment_expense (payment_id, expense_id),
            INDEX idx_bill                   (bill_id),
            INDEX idx_expense                (expense_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_allocation_payment',
            'payment_id', BillPaymentTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_allocation_bill',
            'bill_id', BillTable::tableName(), 'id', 'CASCADE');
    }
}
