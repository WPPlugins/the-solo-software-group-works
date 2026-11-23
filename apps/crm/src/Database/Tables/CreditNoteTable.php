<?php
// src/Database/Tables/CreditNoteTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Client-scoped credits applicable to invoices. source_kind says
 * where a credit came from and so whose money it is
 * (CREDIT_NOTES.md, Two kinds of credit): reduction and overpayment
 * are the two automatic paths, payment is money a client paid before
 * Works that no invoice had used, goodwill is a credit the business
 * gave, which comes off an invoice and is never paid out, and NULL
 * is a credit issued by hand as the client's money. issued_on is the
 * day a credit arose where that is not the day its row was written:
 * a credit brought in from another product, and the notes a split
 * makes, which keep their parent's day. split_from_id names that
 * parent.
 */
final class CreditNoteTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'credit_notes'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference_number      VARCHAR(20) NULL,
            client_id             BIGINT UNSIGNED NOT NULL,
            source_invoice_id     BIGINT UNSIGNED NULL,
            applied_invoice_id    BIGINT UNSIGNED NULL,
            amount                DECIMAL(12,2) NOT NULL,
            reason                TEXT NULL,
            status                ENUM('available','applied','voided','refunded') NOT NULL DEFAULT 'available',
            created_by            BIGINT UNSIGNED NULL,
            applied_at            DATETIME NULL,
            refunded_at           DATETIME NULL,
            refund_method         ENUM('stripe','other') NULL,
            source_kind           ENUM('reduction','overpayment','payment','goodwill') NULL,
            issued_on             DATE NULL,
            split_from_id         BIGINT UNSIGNED NULL,
            public_token          VARCHAR(100) NULL,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference  (reference_number),
            UNIQUE INDEX idx_token      (public_token),
            INDEX idx_client            (client_id),
            INDEX idx_status            (status),
            INDEX idx_source            (source_invoice_id),
            INDEX idx_applied           (applied_invoice_id),
            INDEX idx_split_from        (split_from_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        $invoices = InvoiceTable::tableName();

        static::addFk($wpdb, $table, 'fk_credit_note_client',
            'client_id', ClientTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_credit_note_source',
            'source_invoice_id', $invoices, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_credit_note_applied',
            'applied_invoice_id', $invoices, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_credit_note_split_from',
            'split_from_id', $table, 'id', 'SET NULL');
    }
}
