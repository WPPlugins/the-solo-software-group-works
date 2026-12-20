<?php
// src/Database/Tables/MailLinkTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * A conversation's party and the records it is filed on (MAIL.md,
 * Parts 9 and 11, Filing): one row for each record, a client, a
 * contact, a vendor, a person, a proposal, an invoice, a job. The
 * record is named by class and id, as the calendar's entries and
 * the files table name theirs, so no platform table keys to an app
 * table. model is the record's own class.
 *
 * how says who filed it: auto, by Mail\Filing's order (the send an
 * email answers, a known address), or hand, by File under. A pair
 * is filed once (idx_link), and idx_model answers which
 * conversations are filed on one record, which every Conversation
 * panel asks. A row goes with its conversation.
 */
final class MailLinkTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'mail_links'; }

    protected function schema(): string
    {
        return "
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            thread_id   BIGINT UNSIGNED NOT NULL,
            model       VARCHAR(120) NOT NULL,
            model_id    BIGINT UNSIGNED NOT NULL,
            how         ENUM('auto','hand') NOT NULL DEFAULT 'auto',
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_link (thread_id, model, model_id),
            INDEX idx_model (model, model_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mail_link_thread',
            'thread_id', MailThreadTable::tableName(), 'id', 'CASCADE');
    }
}
