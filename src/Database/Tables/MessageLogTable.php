<?php
// src/Database/Tables/MessageLogTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Outbound message send log. Every send attempt gets a row
 * with rendered content for audit trail.
 */
final class MessageLogTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'message_log'; }

    protected function schema(): string
    {
        return "
            id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            message_id       BIGINT UNSIGNED NULL,
            source_type      ENUM('notifier','campaign','manual') NOT NULL DEFAULT 'notifier',
            source_id        BIGINT UNSIGNED NULL,
            type             ENUM('email','mms') NOT NULL,

            recipient_email  VARCHAR(255) NULL,
            recipient_phone  VARCHAR(50) NULL,
            recipient_model  VARCHAR(100) NULL,
            recipient_id     BIGINT UNSIGNED NULL,
            sender_user_id   BIGINT UNSIGNED NULL,

            subject_rendered VARCHAR(255) NULL,
            body_rendered    LONGTEXT NULL,

            status           ENUM('queued','sent','failed','bounced') NOT NULL DEFAULT 'queued',
            error_message    TEXT NULL,
            sent_at          DATETIME NULL,
            created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_message    (message_id),
            INDEX idx_source     (source_type, source_id),
            INDEX idx_type       (type),
            INDEX idx_status     (status),
            INDEX idx_recipient  (recipient_model, recipient_id),
            INDEX idx_sender     (sender_user_id),
            INDEX idx_sent_at    (sent_at),
            INDEX idx_created    (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_log_message',
            'message_id', MessageTable::tableName(), 'id', 'SET NULL');
    }
}
