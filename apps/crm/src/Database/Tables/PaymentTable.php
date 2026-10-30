<?php
// src/Database/Tables/PaymentTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Payments and refunds. Refunds are negative-amount
 * records with type='refund'.
 */
final class PaymentTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'payments'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id            BIGINT UNSIGNED NOT NULL,
            type                  ENUM('payment','refund') NOT NULL,
            amount                DECIMAL(12,2) NOT NULL,
            method                ENUM('stripe','other') NOT NULL DEFAULT 'other',
            status                ENUM('completed','pending','failed') NOT NULL DEFAULT 'completed',

            stripe_session_id     VARCHAR(255) NULL,
            stripe_payment_intent VARCHAR(255) NULL,
            stripe_refund_id      VARCHAR(255) NULL,

            reference_note        VARCHAR(255) NULL,

            refund_reason         TEXT NULL,
            refund_requested_by   ENUM('admin','client') NULL,
            refund_approved_by    BIGINT UNSIGNED NULL,
            refund_approved_at    DATETIME NULL,
            refund_credit_note_id BIGINT UNSIGNED NULL,
            refund_kind           ENUM('reversal','writeoff') NULL,

            recorded_by           BIGINT UNSIGNED NULL,
            paid_at               DATETIME NULL,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_invoice     (invoice_id),
            INDEX idx_type        (type),
            INDEX idx_status      (status),
            INDEX idx_stripe_pi   (stripe_payment_intent),
            INDEX idx_refund_credit_note (refund_credit_note_id),
            INDEX idx_refund_kind (refund_kind),
            INDEX idx_created     (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_payment_invoice',
            'invoice_id', InvoiceTable::tableName(), 'id', 'CASCADE');
    }
}
