<?php
// src/Database/Tables/MailboxFolderTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Where reading stands in one folder of a mailbox (MAIL.md, Parts 7
 * and 9). Works follows a folder by its role: the Inbox, and Sent,
 * Junk, Archive and Trash where the server has one. So a row is a
 * mailbox's one folder of a role, and path is where the server keeps
 * it today.
 *
 * uid_validity and uid_next are the server's own numbers as the last
 * visit left them: every email from uid_next on is new, and a changed
 * uid_validity means the server has renumbered the folder. messages
 * and unseen are its counts at that visit. A folder where none of the
 * four has moved costs one question and is not opened.
 */
final class MailboxFolderTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'mailbox_folders'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            mailbox_id    BIGINT UNSIGNED NOT NULL,
            role          ENUM('inbox','sent','junk','archive','trash') NOT NULL,
            path          VARCHAR(255) NOT NULL,

            uid_validity  INT UNSIGNED NOT NULL DEFAULT 0,
            uid_next      INT UNSIGNED NOT NULL DEFAULT 0,
            messages      INT UNSIGNED NOT NULL DEFAULT 0,
            unseen        INT UNSIGNED NOT NULL DEFAULT 0,
            synced_at     DATETIME NULL,

            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_mailbox_role (mailbox_id, role)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mailbox_folder_mailbox',
            'mailbox_id', MailboxTable::tableName(), 'id', 'CASCADE');
    }
}
