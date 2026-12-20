<?php
// src/Database/Tables/MailItemTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * One email in a mailbox, as Works keeps it (MAIL.md, Parts 7 and 9):
 * who, when, the subject, a preview and the attachments by name. The
 * email itself stays on the server, which is the store.
 *
 * A row is known by where the server keeps it: the mailbox, the
 * folder, and uid, the number the server gave the email there. uid is
 * empty while that place is unknown, after a server has renumbered
 * the folder and before a visit has met the email again. internet_id
 * is the email's own Message-ID with its angle brackets, as
 * tssg_works_message_log keeps the id of a send, so a reply's
 * in_reply_to finds the send it answers. An id longer than the column
 * is not kept.
 *
 * state says received or sent, and gone once the email is no longer
 * where the row says: deleted, or moved to a folder Works does not
 * follow. An email moved between two folders Works follows keeps its
 * row. received_at is when the server took the email in, whichever
 * way it travelled. thread_id is empty for an email that is part of
 * no conversation, a delivery report about a send of Works' own.
 *
 * An email a person writes in Works is a row too, from its first
 * keystroke: a draft, then outgoing while it waits for its time
 * (send_after), sending while Mail\Outbox holds it (leased_at,
 * attempts), and sent, or failed with the server's words
 * (error_message). It has no folder and no uid until a visit meets
 * the copy in the mailbox's Sent folder and gives the row its place.
 * sender_user_id is who wrote it, and bcc_json who was copied
 * unseen, which only an email written here knows. via_ai marks a
 * draft the assistant wrote, until the person changes what it says
 * (Part 10). promotional is its writer's This is promotional: the
 * email sells, so it goes to one client and leaves with the footer,
 * the postal address and that client's unsubscribe link (Part 18).
 * separately is Send separately: each person in To gets a copy of
 * their own, which Mail\Copies makes as the email leaves, a row each,
 * paced as a list's emails are (Part 25). as_business marks a draft
 * its writer sends as the business: it leaves through the send's
 * confirm and the queue, never through Mail\Outbox, and its mailbox
 * only holds it as its writer's draft. quoted_item_id is
 * the earlier email that rides underneath when this one leaves: the
 * one a reply answers, or the one a forward carries. Mail\Outbox adds
 * it as the email is sent, so the row keeps the writer's own words.
 *
 * body_html and body_text are the email's words, kept when it is
 * first opened: body_html as Mail\SafeHtml cleaned it, or as the
 * email editor wrote it for an email written here. judged is what
 * Mail\SenderJudge made of the sender, auth what the mailbox's own
 * server said of the sender's address, and impostor that the name
 * on the email belongs to someone the business knows at another
 * address, or that the address is the business's own or a party's
 * and that check failed (SenderJudge::impostor()). rescued marks an
 * email of someone the business knows that its server had put in
 * Junk and Works brought back to the Inbox, so the email can say
 * where it was found.
 *
 * subject_model and subject_id name the record the email is about,
 * by class and id as the message queue names a send's subject
 * (MAIL.md, Part 11): a draft started from a record carries it, so
 * the free edition finds the draft again on that record, and the
 * email's rows in the Messages log say it too. idx_subject answers
 * what was written about one record. body_kept says the email's
 * words stay on its row when a cache of words is trimmed, since its
 * conversation is filed (Part 7).
 */
final class MailItemTable extends AbstractTable
{
    protected const MODULE = 'works';

    /** The states an email written in Works passes through joined the column in 3.1.0. */
    protected const ENUM_EXPECT = ['state' => ['received', 'draft', 'outgoing', 'sending', 'sent', 'failed', 'gone']];

    protected static function tableSuffix(): string { return 'mail_items'; }

    protected function schema(): string
    {
        return "
            id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            thread_id        BIGINT UNSIGNED NULL,
            mailbox_id       BIGINT UNSIGNED NOT NULL,
            folder_id        BIGINT UNSIGNED NULL,
            uid              INT UNSIGNED NULL,

            internet_id      VARCHAR(255) NULL,
            in_reply_to      VARCHAR(255) NULL,
            direction        ENUM('in','out') NOT NULL DEFAULT 'in',
            state            ENUM('received','draft','outgoing','sending','sent','failed','gone') NOT NULL DEFAULT 'received',

            from_address     VARCHAR(255) NULL,
            from_name        VARCHAR(255) NULL,
            to_json          TEXT NULL,
            cc_json          TEXT NULL,
            bcc_json         TEXT NULL,
            subject          VARCHAR(255) NULL,
            snippet          VARCHAR(255) NULL,
            seen             TINYINT(1) NOT NULL DEFAULT 0,
            answered         TINYINT(1) NOT NULL DEFAULT 0,
            attachments_json TEXT NULL,

            body_text        MEDIUMTEXT NULL,
            body_html        MEDIUMTEXT NULL,
            body_kept        TINYINT(1) NOT NULL DEFAULT 0,
            judged           ENUM('known','ours','stranger','bulk','form','junk') NULL,
            auth             ENUM('pass','fail','none','unknown') NULL,
            impostor         TINYINT(1) NOT NULL DEFAULT 0,
            rescued          TINYINT(1) NOT NULL DEFAULT 0,

            sender_user_id   BIGINT UNSIGNED NULL,
            via_ai           TINYINT(1) NOT NULL DEFAULT 0,
            promotional      TINYINT(1) NOT NULL DEFAULT 0,
            separately       TINYINT(1) NOT NULL DEFAULT 0,
            as_business      TINYINT(1) NOT NULL DEFAULT 0,
            quoted_item_id   BIGINT UNSIGNED NULL,
            send_after       DATETIME NULL,
            attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
            leased_at        DATETIME NULL,
            error_message    TEXT NULL,
            sent_at          DATETIME NULL,

            subject_model    VARCHAR(120) NULL,
            subject_id       BIGINT UNSIGNED NULL,

            received_at      DATETIME NULL,
            created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_place (mailbox_id, folder_id, uid),
            INDEX idx_thread      (thread_id, received_at),
            INDEX idx_internet_id (internet_id(191)),
            INDEX idx_in_reply_to (in_reply_to(191)),
            INDEX idx_outgoing    (state, send_after),
            INDEX idx_subject     (subject_model, subject_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mail_item_mailbox',
            'mailbox_id', MailboxTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_mail_item_folder',
            'folder_id', MailboxFolderTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_mail_item_thread',
            'thread_id', MailThreadTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_mail_item_sender',
            'sender_user_id', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_mail_item_quoted',
            'quoted_item_id', static::tableName(), 'id', 'SET NULL');
    }
}
