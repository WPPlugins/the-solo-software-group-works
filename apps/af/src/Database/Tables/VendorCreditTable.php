<?php
// src/Database/Tables/VendorCreditTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A credit held with a vendor and applied to one bill, the CRM credit
 * note's single applied_invoice_id in Books' terms (modules/expenses.md
 * 3 and 5, ERD.md table 15). account_id is the category the credit
 * reduces, a plain column. A credit is never trashed: voided_at is its
 * end, and amount, credit_date, account_id and vendor_id are frozen
 * once posted, which the repository holds.
 */
final class VendorCreditTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'vendor_credits'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference         VARCHAR(20) NULL,
            vendor_id         BIGINT UNSIGNED NOT NULL,
            credit_date       DATE NOT NULL,
            amount            DECIMAL(14,2) NOT NULL,
            account_id        BIGINT UNSIGNED NOT NULL,
            reason            TEXT NULL,
            status            ENUM('available','applied','voided') NOT NULL DEFAULT 'available',
            applied_bill_id   BIGINT UNSIGNED NULL,
            applied_at        DATETIME NULL,
            voided_at         DATETIME NULL,
            created_by        BIGINT UNSIGNED NULL,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference (reference),
            INDEX idx_vendor           (vendor_id),
            INDEX idx_status           (status),
            INDEX idx_applied          (applied_bill_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_vendor_credit_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_vendor_credit_bill',
            'applied_bill_id', BillTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_vendor_credit_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
