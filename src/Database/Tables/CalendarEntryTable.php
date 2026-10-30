<?php
// src/Database/Tables/CalendarEntryTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Calendar entries, the twelfth shared table: any module can
 * declare rows here, so it carries the platform prefix rather
 * than a module's.
 *
 * One row per day per subject. The first day's row is keyed
 * 'main' and the rest 'd2' to 'd31', each carrying span_day and
 * span_days, so every window query is a bounded starts_at range
 * on an index. A project is the one subject that keeps a single
 * row across its whole span; there are few, read through
 * idx_kind_end.
 *
 * starts_at and ends_at are site-local wall-clock times, as the
 * subjects store their dates and times.
 *
 * Only CalendarReconciler writes it, from what each subject
 * declares. Polymorphic like the activity log, so there are no
 * FKs: a cascade that removes a subject leaves its rows behind,
 * and forceDelete() and the daily orphan sweep forget them.
 */
final class CalendarEntryTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'calendar_entries'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            subject_model   VARCHAR(120) NOT NULL,
            subject_id      BIGINT UNSIGNED NOT NULL,
            entry_key       VARCHAR(16) NOT NULL DEFAULT 'main',
            kind            VARCHAR(20) NOT NULL,
            status          VARCHAR(20) NULL,
            user_id         BIGINT UNSIGNED NULL,
            lead_user_id    BIGINT UNSIGNED NULL,
            client_id       BIGINT UNSIGNED NULL,
            job_id          BIGINT UNSIGNED NULL,
            starts_at       DATETIME NOT NULL,
            ends_at         DATETIME NOT NULL,
            all_day         TINYINT(1) NOT NULL DEFAULT 0,
            blocks_time     TINYINT(1) NOT NULL DEFAULT 1,
            span_day        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            span_days       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            uid             VARCHAR(191) NOT NULL,
            sequence        INT UNSIGNED NOT NULL DEFAULT 0,
            fingerprint     CHAR(32) NOT NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX uq_subject_key (subject_model, subject_id, entry_key),
            INDEX idx_user_start  (user_id, starts_at),
            INDEX idx_lead_start  (lead_user_id, starts_at),
            INDEX idx_start       (starts_at),
            INDEX idx_kind_end    (kind, ends_at),
            INDEX idx_uid         (uid),
            INDEX idx_job         (job_id),
            INDEX idx_client      (client_id)";
    }
}
