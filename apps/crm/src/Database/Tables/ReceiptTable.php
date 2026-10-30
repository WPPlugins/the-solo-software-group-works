<?php
// src/Database/Tables/ReceiptTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/** Auto-generated receipts for completed payments. */
final class ReceiptTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'receipts'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            payment_id        BIGINT UNSIGNED NOT NULL,
            invoice_id        BIGINT UNSIGNED NOT NULL,
            reference_number  VARCHAR(20) NOT NULL,
            public_token      VARCHAR(64) NOT NULL,

            amount            DECIMAL(12,2) NOT NULL,
            method            ENUM('stripe','other') NOT NULL DEFAULT 'other',
            method_detail     VARCHAR(255) NULL,
            remaining_balance DECIMAL(12,2) DEFAULT 0.00,

            sent_at           DATETIME NULL,
            viewed_at         DATETIME NULL,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at        DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference    (reference_number),
            UNIQUE INDEX idx_token        (public_token),
            INDEX idx_payment             (payment_id),
            INDEX idx_invoice             (invoice_id),
            INDEX idx_created             (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_receipt_payment',
            'payment_id', PaymentTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_receipt_invoice',
            'invoice_id', InvoiceTable::tableName(), 'id', 'CASCADE');
    }
}
