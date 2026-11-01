<?php
// src/Database/Tables/MessageQueueTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Deferred message send queue. Each row is one message to one
 * recipient at one scheduled time. ProcessMessageQueue leases
 * and dispatches pending rows.
 *
 * managed_by names the system that owns a row. ScheduleReconciler
 * stamps its own rows and only reads back rows carrying its stamp,
 * so a row parked here by anything else is never swept up by its
 * cancel-what-is-no-longer-desired pass.
 *
 * batch_key groups the rows of one bulk send so a batch can be
 * tallied or cancelled as a unit, which subject_model alone cannot
 * do when every row of the batch points at a different record.
 *
 * required_tier is the SMS consent a literal row needs at drain.
 * A literal row carries a rendered body and no slug, so nothing
 * at drain time can classify it; the tier is computed at enqueue
 * where the full context exists. Slug rows re-resolve their own
 * notifier through NotificationService and ignore this column, so
 * a checkbox ticked after enqueue still takes effect for them.
 *
 * It defaults to written so a row written by a path that forgot
 * to set it refuses against an express recipient rather than
 * sending ungated. The holding is still read live at drain, so a
 * recipient who sends STOP between queueing and sending is still
 * refused.
 */
final class MessageQueueTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'message_queue'; }

    /*
     * uq_message deliberately excludes status.
     *
     * One message to one recipient about one subject at one time
     * is a single fact, and it stays that fact while the row moves
     * from pending to processing to sent. With status inside the
     * key the constraint meant something different at every stage:
     * duplicate rows were legal as long as their statuses differed,
     * and any transition into a status a sibling already occupied
     * threw a duplicate-key error. The queue could jam on its own
     * backlog, which it did.
     *
     * The key was uq_dedup until 2.0.1. status left its column list
     * on 10 August 2026, but dbDelta never drops or alters an index,
     * so a table created before then kept the seven-column key and
     * every pass tried to add the six-column one under the same
     * name, which the server refused. Declared under a new name,
     * the six-column key is added beside the old one, and
     * UpgradeRunner::dropQueueDedupIndex() removes uq_dedup once it
     * is there.
     */
    protected function schema(): string
    {
        return "
            id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

            message_slug     VARCHAR(100) NULL,
            rendered_subject VARCHAR(255) NULL,
            rendered_body    LONGTEXT NULL,

            recipient_model  VARCHAR(120) NULL,
            recipient_id     BIGINT UNSIGNED NULL,

            subject_model    VARCHAR(120) NULL,
            subject_id       BIGINT UNSIGNED NULL,

            gate_class       VARCHAR(120) NULL,
            gate_method      VARCHAR(60)  NULL,

            managed_by       VARCHAR(20) NULL,
            batch_key        VARCHAR(64) NULL,

            context_json     JSON NULL,

            required_tier    ENUM('express','written') NOT NULL DEFAULT 'written',

            scheduled_for    DATETIME NOT NULL,
            status           ENUM('pending','processing','sent','failed','cancelled') NOT NULL DEFAULT 'pending',
            attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts     TINYINT UNSIGNED NOT NULL DEFAULT 3,
            error_message    TEXT NULL,

            leased_at        DATETIME NULL,
            sent_at          DATETIME NULL,
            created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_status_scheduled (status, scheduled_for),
            INDEX idx_slug             (message_slug),
            INDEX idx_recipient        (recipient_model, recipient_id),
            INDEX idx_subject          (subject_model, subject_id, status),
            INDEX idx_batch            (batch_key, status),
            INDEX idx_created          (created_at),
            UNIQUE INDEX uq_message    (subject_model, subject_id, message_slug, recipient_model, recipient_id, scheduled_for)";
    }
}
