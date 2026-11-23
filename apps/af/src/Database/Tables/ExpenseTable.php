<?php
// src/Database/Tables/ExpenseTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A purchase paid at the time (modules/expenses.md 3, ERD.md table
 * 17). paid_by says whose money: an account of the business
 * (paid_from_account_id, Undeposited Funds while unset), the owner's
 * own, or a team member's (paid_by_user_id), whose reimbursement is a
 * payment to the staff vendor. total is the sum of the lines; the
 * vendor is optional, since a payee may be kept as typed. client_ref,
 * job_ref and billed_line_ref hold CRM ids with no key. An expense
 * rides the draft and trash machinery every CRM record uses.
 *
 * The allocation table's key to expenses is added here, since
 * bill_payment_allocations is created before expenses in ERD.md's
 * order and a key needs its target table to exist.
 */
final class ExpenseTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'expenses'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference             VARCHAR(20) NULL,
            expense_date          DATE NOT NULL,
            vendor_id             BIGINT UNSIGNED NULL,
            payee                 VARCHAR(255) NULL,
            paid_by               ENUM('account','owner','staff') NOT NULL DEFAULT 'account',
            paid_from_account_id  BIGINT UNSIGNED NULL,
            paid_by_user_id       BIGINT UNSIGNED NULL,
            method                ENUM('card','cash','check','ach','other') NULL,
            total                 DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            tax_amount            DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            currency              CHAR(3) NOT NULL,
            client_ref            BIGINT UNSIGNED NULL,
            job_ref               BIGINT UNSIGNED NULL,
            billable              TINYINT(1) NOT NULL DEFAULT 0,
            markup_percent        DECIMAL(5,2) NULL,
            billed_line_ref       BIGINT UNSIGNED NULL,
            billed_at             DATETIME NULL,
            memo                  TEXT NULL,
            is_recurring          TINYINT(1) NOT NULL DEFAULT 0,
            recurring_frequency   ENUM('weekly','biweekly','monthly','quarterly','annually','custom') NULL,
            custom_interval_days  INT NULL,
            next_generation_date  DATE NULL,
            recurring_source_id   BIGINT UNSIGNED NULL,
            recurring_review      TINYINT(1) NOT NULL DEFAULT 0,
            source                ENUM('manual','inbox','field','recurring','bank_line') NOT NULL DEFAULT 'manual',
            created_by            BIGINT UNSIGNED NULL,
            draft                 TINYINT(1) NOT NULL DEFAULT 1,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference  (reference),
            INDEX idx_date              (expense_date),
            INDEX idx_vendor            (vendor_id),
            INDEX idx_paid_from         (paid_from_account_id),
            INDEX idx_job               (job_ref),
            INDEX idx_billable          (billable, billed_line_ref),
            INDEX idx_recurring_src     (recurring_source_id),
            INDEX idx_next_generation   (next_generation_date),
            INDEX idx_draft             (draft),
            INDEX idx_deleted           (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_expense_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_expense_paid_from',
            'paid_from_account_id', AccountTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_expense_paid_by_user',
            'paid_by_user_id', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_expense_recurring_source',
            'recurring_source_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_expense_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');

        // A team member's reimbursement allocates against the expense
        // they fronted (ERD.md table 14); the allocation table came first.
        static::addFk($wpdb, BillPaymentAllocationTable::tableName(), 'fk_af_allocation_expense',
            'expense_id', $table, 'id', 'CASCADE');
    }
}
