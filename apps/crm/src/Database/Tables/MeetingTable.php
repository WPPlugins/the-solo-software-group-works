<?php
// src/Database/Tables/MeetingTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Meetings/appointments, optionally linked to a job.
 * Status: draft -> pending -> accepted/rejected/rescheduled,
 * with cancelled reachable from any live state.
 *
 * host_user_id is the meeting's owner, the user the calendar
 * scopes it to. It is stamped once, when the meeting is created,
 * and a counter or a reschedule never restamps it.
 */
final class MeetingTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'meetings'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            client_id             BIGINT UNSIGNED NOT NULL,
            contact_id            BIGINT UNSIGNED NULL,
            job_id                BIGINT UNSIGNED NULL,
            host_user_id          BIGINT UNSIGNED NULL,
            title                 VARCHAR(255) NULL,
            description           TEXT NULL,
            proposed_date         DATE NULL,
            proposed_time         TIME NULL,
            duration_minutes      INT NULL,
            location              VARCHAR(500) NULL,
            status                ENUM('draft','pending','accepted','rejected','rescheduled','cancelled') NOT NULL DEFAULT 'draft',

            client_proposed_date  DATE NULL,
            client_proposed_time  TIME NULL,
            reject_reason         TEXT NULL,
            responded_at          DATETIME NULL,

            public_token          VARCHAR(100) NULL,

            sent_at               DATETIME NULL,
            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_token    (public_token),
            INDEX idx_client          (client_id),
            INDEX idx_job             (job_id),
            INDEX idx_status          (status),
            INDEX idx_date            (proposed_date),
            INDEX idx_host_date       (host_user_id, proposed_date)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_meeting_client',
            'client_id', ClientTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_meeting_contact',
            'contact_id', ContactTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_meeting_job',
            'job_id', JobTable::tableName(), 'id', 'SET NULL');
    }
}
