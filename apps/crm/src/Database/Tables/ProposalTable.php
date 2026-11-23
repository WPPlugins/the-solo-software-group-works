<?php
// src/Database/Tables/ProposalTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Proposals table with type discriminator (quote/estimate/custom/service_plan).
 * Line items live in ProposalLineItemTable.
 */
final class ProposalTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'proposals'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title                 VARCHAR(255) NULL,
            type                  ENUM('quote','estimate','custom','service_plan') NOT NULL DEFAULT 'quote',
            reference_number      VARCHAR(20) NULL,
            client_id             BIGINT UNSIGNED NULL,
            contact_id            BIGINT UNSIGNED NULL,
            prepared_by           BIGINT UNSIGNED NULL,
            status                ENUM('draft','sent','viewed','accepted','rejected','revised','expired') NOT NULL DEFAULT 'draft',

            version               INT UNSIGNED NOT NULL DEFAULT 1,
            parent_id             BIGINT UNSIGNED NULL,
            converted_from_id     BIGINT UNSIGNED NULL,

            job_type              ENUM('project','service') NULL,
            description           TEXT NULL,
            personal_note         TEXT NULL,
            start_date            DATE NULL,
            end_date              DATE NULL,

            subtotal              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            discount_amount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            discount_is_percent   TINYINT(1) NOT NULL DEFAULT 0,
            tax_rate              DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
            tax_rate_ref          VARCHAR(64) NULL,
            tax_amount            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            total                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            currency              CHAR(3) NULL,

            deposit_amount        DECIMAL(12,2) NULL,
            deposit_is_percent    TINYINT(1) NOT NULL DEFAULT 0,
            deposit_due           VARCHAR(20) NULL,
            deposit_invoice_id    BIGINT UNSIGNED NULL,

            service_frequency     VARCHAR(20) NULL,
            service_interval_days INT NULL,
            billing_frequency     VARCHAR(20) NULL,
            billing_interval_days INT NULL,
            billing_timing        ENUM('advance','arrears') NULL,
            billing_method        ENUM('level','metered') NULL,
            visit_count_estimate  INT NULL,
            visit_count_user_set  TINYINT(1) NOT NULL DEFAULT 0,
            setup_fee             DECIMAL(12,2) NULL,
            setup_invoice_id      BIGINT UNSIGNED NULL,
            provision_intent      ENUM('service','billing_only','none','attach','supersede') NULL,
            provision_service_id  BIGINT UNSIGNED NULL,
            provisioned_at        DATETIME NULL,

            discount_code         VARCHAR(50) NULL,
            discount_description  VARCHAR(255) NULL,

            terms_override        TEXT NULL,

            expiry_date           DATE NULL,
            expiry_reminder_days  INT NULL,

            followup_days         INT NULL,

            sent_at               DATETIME NULL,
            viewed_at             DATETIME NULL,
            accepted_at           DATETIME NULL,
            rejected_at           DATETIME NULL,
            expired_at            DATETIME NULL,
            reject_reason         TEXT NULL,

            public_token          VARCHAR(100) NULL,
            admin_signature       TEXT NULL,
            client_signature      TEXT NULL,
            client_signed_at      DATETIME NULL,
            client_signed_ip      VARCHAR(45) NULL,
            client_signed_ua      VARCHAR(255) NULL,
            client_printed_name   VARCHAR(255) NULL,
            
            preset_id             BIGINT UNSIGNED NULL,
            title_template        VARCHAR(255) NULL,
            title_user_set        TINYINT(1) NOT NULL DEFAULT 0,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,
            draft                 TINYINT(1) NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference  (reference_number),
            UNIQUE INDEX idx_token      (public_token),
            INDEX idx_client            (client_id),
            INDEX idx_contact           (contact_id),
            INDEX idx_type              (type),
            INDEX idx_status            (status),
            INDEX idx_parent            (parent_id),
            INDEX idx_converted         (converted_from_id),
            INDEX idx_expiry            (expiry_date),
            INDEX idx_draft             (draft),
            INDEX idx_created           (created_at),
            INDEX idx_prepared          (prepared_by),
            INDEX idx_preset            (preset_id),
            INDEX idx_provisioned       (provisioned_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_proposal_client',
            'client_id', ClientTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_proposal_contact',
            'contact_id', ContactTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_proposal_parent',
            'parent_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_proposal_converted',
            'converted_from_id', $table, 'id', 'SET NULL');

        // fk_proposal_provision_service (provision_service_id -> jobs)
        // is added by JobTable, which is created after this table.
    }
}
