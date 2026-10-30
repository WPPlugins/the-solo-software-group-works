<?php
// src/Database/Tables/JobTaskTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/** Lightweight checklist items for any job type. */
final class JobTaskTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'job_tasks'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id                BIGINT UNSIGNED NOT NULL,
            title                 VARCHAR(255) NOT NULL,
            description           TEXT NULL,
            due_date              DATE NULL,
            remind                TINYINT(1) NOT NULL DEFAULT 0,
            remind_days           INT NULL,
            is_completed          TINYINT(1) NOT NULL DEFAULT 0,
            completed_at          DATETIME NULL,
            completed_notes       TEXT NULL,
            completed_by          BIGINT UNSIGNED NULL,
            notified_at           DATETIME NULL,
            sort_order            INT NOT NULL DEFAULT 0,
            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_job         (job_id),
            INDEX idx_sort        (sort_order),
            INDEX idx_due         (due_date),
            INDEX idx_completed   (is_completed)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_task_job',
            'job_id', JobTable::tableName(), 'id', 'CASCADE');
    }
}
