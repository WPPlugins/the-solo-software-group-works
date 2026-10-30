<?php
// src/Database/Tables/ServiceVisitTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Service visits. One row per scheduled occurrence of a
 * recurring service, generated ahead of time by cron. The
 * after-action service log is a separate row tied back via
 * service_logs.visit_id. No draft, no soft delete: visits are
 * real rows, and a future scheduled visit with no log is hard
 * deleted when its service ends.
 *
 * visit_time and duration_hours are per-visit overrides. NULL
 * means "use the service default", so an untouched visit follows
 * the schedule and a set one keeps its own time when the service
 * default later changes.
 *
 * public_token authorises the calendar (.ics) download that the
 * visit reminders link to. Both the client and the assigned
 * servicer follow the same URL.
 *
 * origin says who made the visit. The generator writes
 * 'generated'; addManual() and a reschedule's replacement write
 * 'manual'. The cadence pass prunes and anchors its grid on
 * generated rows only, so a visit added by hand is neither pruned
 * as off-grid nor taken for the grid's start; ending a service
 * still drops both kinds.
 *
 * end_date is the inclusive last day of a multi-day visit, NULL
 * for a single day, and at most scheduled_date + 30
 * (ServiceVisit::MAX_SPAN_DAYS). On a multi-day visit, visit_time
 * and duration_hours are a daily window.
 *
 * unassigned marks a visit a manager left with no servicer on
 * purpose. It counts only while assigned_user_id is NULL: a NULL
 * assignee otherwise means "the service lead", and an unassigned
 * visit follows nobody, the lead included, until someone is picked.
 *
 * root_visit_id is the first visit of a reschedule chain, NULL
 * when the visit is its own root, so the chain's calendar UID
 * holds without walking rescheduled_from one hop at a time.
 *
 * idx_rescheduled_from serves findReplacement(), the hop from a
 * moved visit to its replacement that currentOccurrence() walks on
 * every view of a moved visit's page and every .ics request for it.
 *
 * uniq_service_date covers the start day only; the days of a span
 * are checked in code. idx_assigned (assigned_user_id) left the
 * schema as the left prefix of idx_assigned_date, and a 1.1.0
 * upgrade step drops it, since dbDelta never drops an index.
 */
final class ServiceVisitTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'service_visits'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id          BIGINT UNSIGNED NOT NULL,
            scheduled_date      DATE NOT NULL,
            status              ENUM('scheduled','skipped','rescheduled','completed') NOT NULL DEFAULT 'scheduled',
            assigned_user_id    BIGINT UNSIGNED NULL,
            unassigned          TINYINT(1) NOT NULL DEFAULT 0,
            skip_reason         VARCHAR(500) NULL,
            reschedule_reason   VARCHAR(500) NULL,
            details             TEXT NULL,
            visit_time          TIME NULL,
            duration_hours      DECIMAL(4,2) NULL,
            rescheduled_to      DATE NULL,
            rescheduled_from    BIGINT UNSIGNED NULL,
            origin              ENUM('generated','manual') NOT NULL DEFAULT 'generated',
            end_date            DATE NULL,
            root_visit_id       BIGINT UNSIGNED NULL,
            billed_invoice_id   BIGINT UNSIGNED NULL,
            public_token        VARCHAR(100) NULL,
            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX uniq_service_date (service_id, scheduled_date),
            INDEX idx_service       (service_id),
            INDEX idx_date          (scheduled_date),
            INDEX idx_status        (status),
            INDEX idx_assigned_date (assigned_user_id, scheduled_date),
            INDEX idx_rescheduled_from (rescheduled_from),
            INDEX idx_billed        (billed_invoice_id),
            UNIQUE INDEX idx_token (public_token)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_service_visit_job',
            'service_id', JobTable::tableName(), 'id', 'CASCADE');
    }
}
