<?php
// src/Database/Tables/MailThreadTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * A conversation in one mailbox (MAIL.md, Parts 7 and 9): the emails
 * Mail\Threader found to answer one another. subject is the
 * conversation's subject without the Re: and Fwd: a reply adds, which
 * is what an email with no ids to go by is matched on, so it is
 * indexed with the mailbox. last_from and last_item_at are who wrote
 * its newest email, and when.
 *
 * state is where the conversation stands for the people who hold the
 * mailbox: open in the Inbox, done, spam or trash. sender_kind is the
 * Inbox tab it is listed under, by who it is with: client, new for a
 * stranger, other for everyone else, and empty until Mail\SenderJudge
 * has looked at it. assigned_to is the person a shared mailbox's
 * conversation was handed to. unread, has_attachments and has_draft
 * are counted from its emails each time one of them changes
 * (MailThreadRepository::recount()), so a list reads one row.
 * idx_mailbox_kind answers which of a mailbox's conversations nobody
 * has judged yet, which every visit asks.
 *
 * filed says the conversation is filed on a record
 * (tssg_works_mail_links, Mail\Filing): it is set with its first link
 * and cleared with its last, so a filed conversation keeps its text
 * (MAIL.md, Part 7) without a list asking the links table.
 *
 * snoozed_until and nudge_at are the two reminders (Part 14,
 * Mail\Reminders): a conversation snoozed until a time is out of the
 * Inbox until then, and one nudged comes back at that time if nobody
 * has answered the email sent before it. Once either has passed, it
 * stays on the row as when the conversation came back, which keeps
 * it at the top of the Inbox with its chip until mail moves it on.
 */
final class MailThreadTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'mail_threads'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            mailbox_id    BIGINT UNSIGNED NOT NULL,
            subject       VARCHAR(255) NOT NULL DEFAULT '',
            last_from     VARCHAR(255) NULL,
            last_item_at  DATETIME NULL,

            state           ENUM('open','done','spam','trash') NOT NULL DEFAULT 'open',
            sender_kind     ENUM('client','new','other') NULL,
            assigned_to     BIGINT UNSIGNED NULL,
            unread          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            has_attachments TINYINT(1) NOT NULL DEFAULT 0,
            has_draft       TINYINT(1) NOT NULL DEFAULT 0,
            filed           TINYINT(1) NOT NULL DEFAULT 0,
            snoozed_until   DATETIME NULL,
            nudge_at        DATETIME NULL,

            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_mailbox_subject (mailbox_id, subject(100)),
            INDEX idx_mailbox_last    (mailbox_id, last_item_at),
            INDEX idx_mailbox_state   (mailbox_id, state, last_item_at),
            INDEX idx_mailbox_kind    (mailbox_id, sender_kind, last_item_at),
            INDEX idx_snoozed_until   (snoozed_until),
            INDEX idx_nudge_at        (nudge_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mail_thread_mailbox',
            'mailbox_id', MailboxTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_mail_thread_assigned_to',
            'assigned_to', $wpdb->users, 'ID', 'SET NULL');
    }
}
