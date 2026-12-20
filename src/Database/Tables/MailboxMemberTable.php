<?php
// src/Database/Tables/MailboxMemberTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Who is on a shared mailbox (MAIL.md, Parts 4 and 9): one row for
 * each person a Works Admin put there, at any Works role. A Works
 * Admin sees every shared mailbox and has no row. added_by is the
 * Works Admin who added the person.
 *
 * A row goes with its mailbox and with its person's account.
 */
final class MailboxMemberTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'mailbox_members'; }

    protected function schema(): string
    {
        return "
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            mailbox_id  BIGINT UNSIGNED NOT NULL,
            user_id     BIGINT UNSIGNED NOT NULL,
            added_by    BIGINT UNSIGNED NULL,
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_member (mailbox_id, user_id),
            INDEX idx_user (user_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mailbox_member_mailbox',
            'mailbox_id', MailboxTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_mailbox_member_user',
            'user_id', $wpdb->users, 'ID', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_mailbox_member_added_by',
            'added_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
