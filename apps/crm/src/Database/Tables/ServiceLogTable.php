<?php
// src/Database/Tables/ServiceLogTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Service logs. One after-action record per service visit,
 * tied to its visit via visit_id. job_id is kept so the
 * per-service logs list keeps working. Created manually after
 * a visit is conducted, never by cron.
 *
 * completed_by is the user who completed the log. It is NULL
 * while the log is open, and for a log completed before 1.1.0.
 *
 * idx_job_date serves every job_id lookup, the newest-first
 * recent logs of a service included, which on idx_job alone walked
 * idx_date across the whole table once a service had enough logs.
 * It replaced idx_job in 1.1.0 (UpgradeRunner drops the old one).
 */
final class ServiceLogTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'service_logs'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id                BIGINT UNSIGNED NOT NULL,
            visit_id              BIGINT UNSIGNED NULL,
            service_date          DATE NOT NULL,
            notes                 TEXT NULL,
            is_completed          TINYINT(1) NOT NULL DEFAULT 0,
            completed_at          DATETIME NULL,
            completed_by          BIGINT UNSIGNED NULL,
            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_job_date    (job_id, service_date),
            INDEX idx_visit       (visit_id),
            INDEX idx_date        (service_date),
            INDEX idx_completed   (is_completed)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_service_log_job',
            'job_id', JobTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_service_log_visit',
            'visit_id', ServiceVisitTable::tableName(), 'id', 'SET NULL');
    }
}
