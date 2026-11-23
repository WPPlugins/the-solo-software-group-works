<?php
// src/Database/Tables/BillPaymentTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Money out to a vendor, allocated across its bills (modules/expenses.md
 * 3 and 5, ERD.md table 13). paying_account_id is a bank, card or
 * Owner's Investment account, a plain column as every account on a
 * document is. A payment is never trashed: voided_at is its end, and
 * amount, paid_on, paying_account_id, vendor_id and method never
 * change once posted, which the repository holds.
 */
final class BillPaymentTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bill_payments'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference           VARCHAR(20) NULL,
            vendor_id           BIGINT UNSIGNED NOT NULL,
            paid_on             DATE NOT NULL,
            amount              DECIMAL(14,2) NOT NULL,
            method              ENUM('check','ach','card','cash','other') NOT NULL DEFAULT 'other',
            reference_note      VARCHAR(100) NULL,
            paying_account_id   BIGINT UNSIGNED NOT NULL,
            memo                TEXT NULL,
            voided_at           DATETIME NULL,
            recorded_by         BIGINT UNSIGNED NULL,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference (reference),
            INDEX idx_vendor           (vendor_id),
            INDEX idx_paid_on          (paid_on),
            INDEX idx_paying_account   (paying_account_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bill_payment_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_bill_payment_recorded_by',
            'recorded_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
