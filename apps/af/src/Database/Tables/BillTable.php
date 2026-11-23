<?php
// src/Database/Tables/BillTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A purchase owed and paid later (modules/expenses.md 3, ERD.md table
 * 11). The amounts are the bill's arithmetic in Money: subtotal is the
 * lines, total adds tax_amount, balance_due takes the payments and
 * credits off, and status follows the amounts in the invoice's words
 * (open, partial, paid) with void an action's. The recurring columns
 * mirror InvoiceTable's, with recurring_review, the "Review each one
 * before it posts" switch, beside them. A bill rides the draft and
 * trash machinery every CRM record uses: the edit page creates the
 * row before a vendor is chosen, so vendor_id is NULL while the bill
 * is a draft and a bill promotes only with one; the vendor key
 * cascades, never reached because a vendor with bills archives
 * instead.
 */
final class BillTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bills'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference             VARCHAR(20) NULL,
            vendor_id             BIGINT UNSIGNED NULL,
            vendor_invoice_no     VARCHAR(100) NULL,
            bill_date             DATE NOT NULL,
            due_date              DATE NULL,
            status                ENUM('open','partial','paid','void') NOT NULL DEFAULT 'open',
            subtotal              DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            tax_amount            DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            total                 DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            amount_paid           DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            credits_applied       DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            balance_due           DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            currency              CHAR(3) NOT NULL,
            memo                  TEXT NULL,
            is_recurring          TINYINT(1) NOT NULL DEFAULT 0,
            recurring_frequency   ENUM('weekly','biweekly','monthly','quarterly','annually','custom') NULL,
            custom_interval_days  INT NULL,
            next_generation_date  DATE NULL,
            recurring_source_id   BIGINT UNSIGNED NULL,
            recurring_review      TINYINT(1) NOT NULL DEFAULT 0,
            voided_at             DATETIME NULL,
            created_by            BIGINT UNSIGNED NULL,
            draft                 TINYINT(1) NOT NULL DEFAULT 1,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference  (reference),
            INDEX idx_vendor            (vendor_id),
            INDEX idx_status            (status),
            INDEX idx_due               (due_date),
            INDEX idx_recurring_src     (recurring_source_id),
            INDEX idx_next_generation   (next_generation_date),
            INDEX idx_draft             (draft),
            INDEX idx_deleted           (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bill_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_bill_recurring_source',
            'recurring_source_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bill_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
