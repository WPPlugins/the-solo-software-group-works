<?php
// src/Database/Tables/MessageLogTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Outbound message send log. Every send attempt gets a row
 * with rendered content for audit trail.
 *
 * mailbox_id names the mailbox an email left through, and is NULL
 * where it went by the site's mailer. internet_id is the Message-ID
 * it left under, as its header carries it, angle brackets included.
 * mailbox_id is indexed with the row's time for the hourly count that
 * paces a mailbox (MAIL.md, Pacing), and internet_id for the reply
 * and the delivery report that name the send they answer (Part 7,
 * Threading; Part 8, Bounces).
 *
 * An email a person wrote has a row for each person it went to as
 * every send has (source_type mail), with source_id its row in
 * tssg_works_mail_items. Its words are kept once, there, and
 * body_rendered is empty (Part 16).
 *
 * subject_model and subject_id name the record a send was about, by
 * class and id as the message queue names it: the proposal a quote
 * email went with, the record an email was written from (Part 11).
 * A reply finds the record through the send it answers, and the
 * record's timeline finds its sends, by idx_subject.
 */
final class MessageLogTable extends AbstractTable
{
    protected const MODULE = 'works';

    /** An email a person wrote joined the column's sources in 3.1.0. */
    protected const ENUM_EXPECT = ['source_type' => ['notifier', 'campaign', 'manual', 'mail']];

    protected static function tableSuffix(): string { return 'message_log'; }

    protected function schema(): string
    {
        return "
            id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            message_id       BIGINT UNSIGNED NULL,
            source_type      ENUM('notifier','campaign','manual','mail') NOT NULL DEFAULT 'notifier',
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

            mailbox_id       BIGINT UNSIGNED NULL,
            internet_id      VARCHAR(255) NULL,
            subject_model    VARCHAR(120) NULL,
            subject_id       BIGINT UNSIGNED NULL,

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
            INDEX idx_created    (created_at),
            INDEX idx_mailbox    (mailbox_id, created_at),
            INDEX idx_internet_id (internet_id(191)),
            INDEX idx_subject    (subject_model, subject_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_log_message',
            'message_id', MessageTable::tableName(), 'id', 'SET NULL');
    }
}
