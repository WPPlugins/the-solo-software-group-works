<?php
// src/Database/Tables/InvoiceTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Invoices table. No type discriminator. Deposit invoices
 * use is_deposit flag, recurring uses recurring config fields.
 * chase_held keeps reminders and late fees off an invoice until a
 * person turns them on: the move from another product sets it on
 * every invoice it brings in (INVOICES.md, Reminders held).
 */
final class InvoiceTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'invoices'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title                 VARCHAR(255) NULL,
            reference_number      VARCHAR(20) NULL,
            client_id             BIGINT UNSIGNED NULL,
            contact_id            BIGINT UNSIGNED NULL,
            proposal_id           BIGINT UNSIGNED NULL,
            service_id            BIGINT UNSIGNED NULL,
            prepared_by           BIGINT UNSIGNED NULL,
            status                ENUM('unsent','sent','viewed','partial','paid','cancelled','superseded','refunded') NOT NULL DEFAULT 'unsent',

            is_deposit            TINYINT(1) NOT NULL DEFAULT 0,
            parent_invoice_id     BIGINT UNSIGNED NULL,

            consolidated_into_id  BIGINT UNSIGNED NULL,
            carried_into_id       BIGINT UNSIGNED NULL,

            subtotal              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            discount_amount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            discount_is_percent   TINYINT(1) NOT NULL DEFAULT 0,
            tax_rate              DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
            tax_rate_ref          VARCHAR(64) NULL,
            tax_amount            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            total                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_paid           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            balance_due           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            deposit_applied       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            credits_applied       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            carried_forward       DECIMAL(12,2) NOT NULL DEFAULT 0.00,

            currency              CHAR(3) NULL,

            discount_code         VARCHAR(50) NULL,
            discount_description  VARCHAR(255) NULL,

            issue_date            DATE NULL,
            due_date              DATE NULL,
            due_date_preset       VARCHAR(20) NULL,

            personal_note         TEXT NULL,
            terms_override        TEXT NULL,
            stipulations          TEXT NULL,

            is_recurring             TINYINT(1) NOT NULL DEFAULT 0,
            recurring_service_id     BIGINT UNSIGNED NULL,
            recurring_frequency      ENUM('weekly','biweekly','monthly','quarterly','annually','custom') NULL,
            recurring_source_id      BIGINT UNSIGNED NULL,
            next_generation_date     DATE NULL,
            custom_interval_days     INT NULL,

            last_late_fee_at      DATETIME NULL,
            chase_held            TINYINT(1) NOT NULL DEFAULT 0,

            preset_id             BIGINT UNSIGNED NULL,
            title_template        VARCHAR(255) NULL,
            title_user_set        TINYINT(1) NOT NULL DEFAULT 0,

            sent_at               DATETIME NULL,
            viewed_at             DATETIME NULL,
            paid_at               DATETIME NULL,
            cancelled_at          DATETIME NULL,
            refunded_at           DATETIME NULL,

            public_token          VARCHAR(100) NULL,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,
            draft                 TINYINT(1) NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference      (reference_number),
            UNIQUE INDEX idx_token          (public_token),
            INDEX idx_client                (client_id),
            INDEX idx_contact               (contact_id),
            INDEX idx_proposal              (proposal_id),
            INDEX idx_service               (service_id),
            INDEX idx_status                (status),
            INDEX idx_parent_invoice        (parent_invoice_id),
            INDEX idx_consolidated          (consolidated_into_id),
            INDEX idx_carried_into          (carried_into_id),
            INDEX idx_recurring_svc         (recurring_service_id),
            INDEX idx_recurring_src         (recurring_source_id),
            INDEX idx_due_date              (due_date),
            INDEX idx_draft                 (draft),
            INDEX idx_created               (created_at),
            INDEX idx_next_gen              (next_generation_date),
            INDEX idx_preset                (preset_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_invoice_client',
            'client_id', ClientTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_contact',
            'contact_id', ContactTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_proposal',
            'proposal_id', ProposalTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_service',
            'service_id', JobTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_parent',
            'parent_invoice_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_consolidated',
            'consolidated_into_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_carried_into',
            'carried_into_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_recurring_svc',
            'recurring_service_id', JobTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_invoice_recurring_src',
            'recurring_source_id', $table, 'id', 'SET NULL');
    }
}
