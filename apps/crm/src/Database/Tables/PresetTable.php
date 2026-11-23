<?php
// src/Database/Tables/PresetTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Reusable field templates for proposals, jobs, and invoices.
 * Applied via snapshot copy.
 *
 * tax_rate is a percent on the same 0-100 scale as every other
 * tax value in the plugin, not a 0-1 fraction.
 */
final class PresetTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'presets'; }

    protected function schema(): string
    {
        return "
            id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name                     VARCHAR(150) NOT NULL,
            admin_note               VARCHAR(500) NULL,
            description              TEXT NULL,
            is_priority              TINYINT(1) NOT NULL DEFAULT 0,

            title_template           VARCHAR(255) NULL,

            personal_note            TEXT NULL,
            terms_override           TEXT NULL,
            tax_rate                 DECIMAL(7,4) NULL,
            tax_rate_ref             VARCHAR(64) NULL,

            deposit_amount           DECIMAL(12,2) NULL,
            deposit_is_percent       TINYINT(1) NULL,
            deposit_due              VARCHAR(20) NULL,
            expiry_days              INT NULL,
            expiry_reminder_days     INT NULL,
            followup_days            INT NULL,

            job_type                 ENUM('project','service') NOT NULL DEFAULT 'project',
            frequency                VARCHAR(20) NULL,
            custom_interval_days     INT NULL,
            service_time             TIME NULL,
            duration_hours           DECIMAL(5,2) NULL,

            invoice_due_preset       VARCHAR(20) NULL,
            recurring_frequency      VARCHAR(20) NULL,

            billing_interval_days    INT NULL,
            billing_timing           ENUM('advance','arrears') NULL,
            billing_method           ENUM('level','metered') NULL,
            setup_fee                DECIMAL(12,2) NULL,
            term_months              INT NULL,

            created_by               BIGINT UNSIGNED NULL,
            last_used_at             DATETIME NULL,
            use_count                INT UNSIGNED NOT NULL DEFAULT 0,

            created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at               DATETIME NULL,
            draft                    TINYINT(1) NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            INDEX idx_deleted_at     (deleted_at),
            INDEX idx_last_used      (last_used_at),
            INDEX idx_is_priority    (is_priority),
            INDEX idx_draft          (draft)";
    }
}
