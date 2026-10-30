<?php
// src/Database/Tables/JobTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Jobs table with type discriminator (project/service).
 * Tasks, service logs, and service visits live in separate
 * tables.
 *
 * Service-only columns (frequency, contract, renewal, visit
 * reminder settings) live here rather than in a side table
 * because both subtypes share one row; they are declared on
 * Service::fieldTypes(), not on AbstractJob.
 */
final class JobTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'jobs'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title                 VARCHAR(255) NULL,
            type                  ENUM('project','service') NOT NULL DEFAULT 'project',
            reference_number      VARCHAR(20) NULL,
            client_id             BIGINT UNSIGNED NULL,
            contact_id            BIGINT UNSIGNED NULL,
            proposal_id           BIGINT UNSIGNED NULL,
            invoice_id            BIGINT UNSIGNED NULL,
            assigned_to           BIGINT UNSIGNED NULL,
            status                ENUM('inactive','active','complete') NOT NULL DEFAULT 'inactive',

            description           TEXT NULL,
            start_date            DATE NULL,
            due_date              DATE NULL,

            remind_admin          TINYINT(1) NOT NULL DEFAULT 0,
            admin_remind_days     INT NULL,

            frequency             ENUM('daily','weekly','biweekly','monthly','quarterly','annually','custom','as_needed') NULL,
            custom_interval_days  INT NULL,
            service_time          TIME NULL,
            duration_hours        DECIMAL(4,2) NULL,
            contract_end          DATE NULL,
            next_service_date     DATE NULL,
            remind_incomplete_log TINYINT(1) NOT NULL DEFAULT 1,

            reminder_days_before     INT NOT NULL DEFAULT 1,
            include_servicer_photo   TINYINT(1) NOT NULL DEFAULT 0,
            include_visit_address    TINYINT(1) NOT NULL DEFAULT 1,
            client_reminder_message  TEXT NULL,
            contract_end_remind_days INT NOT NULL DEFAULT 30,

            renewal_term          VARCHAR(20) NULL,
            public_token          VARCHAR(100) NULL,

            estimated_cost        DECIMAL(12,2) NULL,
            actual_cost           DECIMAL(12,2) NULL,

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
            INDEX idx_proposal          (proposal_id),
            INDEX idx_type              (type),
            INDEX idx_status            (status),
            INDEX idx_assigned          (assigned_to),
            INDEX idx_draft             (draft),
            INDEX idx_next_service      (next_service_date),
            INDEX idx_created           (created_at),
            INDEX idx_preset            (preset_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_job_client',
            'client_id', ClientTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_job_contact',
            'contact_id', ContactTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_job_proposal',
            'proposal_id', ProposalTable::tableName(), 'id', 'SET NULL');

        // The proposals table's key to this one. The registry creates
        // proposals first (jobs reference them), and a key cannot point
        // at a table that does not exist yet, so it is added here.
        static::addFk($wpdb, ProposalTable::tableName(), 'fk_proposal_provision_service',
            'provision_service_id', $table, 'id', 'SET NULL');
    }
}
