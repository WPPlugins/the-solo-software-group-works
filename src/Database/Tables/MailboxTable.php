<?php
// src/Database/Tables/MailboxTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * A business mailbox Works signs in to, to send and, with the inbox,
 * to read (MAIL.md, Parts 4, 7 and 9). source says whether the
 * mailbox is at the web host or somewhere else, and host_adapter
 * names the adapter that made it at the host, where one did.
 * tls_name is the name the server's certificate is checked against,
 * where the server answers under another name than the one it is
 * reached by; the check itself is never off.
 *
 * password is what Crypt::encrypt() returns, never the password. No
 * page, log line or error is handed the column.
 *
 * The reading columns are MailSync's. imap_host, imap_port and
 * imap_security are the server it found to read the mailbox by, and
 * empty until it has found one. read_since is the moment reading
 * began: nothing that arrived before it is kept. last_synced_at is
 * the last visit that ended well. sync_error says in a sentence why
 * the mailbox cannot be read, and sync_after is when reading is
 * tried again. They are apart from status and last_error, which are
 * the sending side's: a mailbox that cannot be read still sends.
 *
 * display_name is what the business calls the mailbox, Front desk
 * or Billing, where a Works Admin gave it a name: a list and a
 * picker say it beside the address.
 *
 * kind says whose the mailbox is: shared, a mailbox with members,
 * or personal, one a person holds, named by user_id. A personal
 * mailbox whose holder is gone has no user_id and waits for a new
 * one. sent_copy says who keeps the copy of an email a person sent:
 * append, where Works adds it to the Sent folder, or server, where
 * the provider keeps its own. signature is what an email written as
 * the mailbox ends with, as plain lines. opened_by and opened_at are
 * the last time a Works Admin took a personal mailbox over, which
 * its holder is shown.
 *
 * auto_clean_months is the mailbox's auto-clean (MAIL.md, Part 15):
 * 0 for Never, else how many months an email stays in Done, Spam and
 * Trash before Tasks\CleanMail deletes it from the server. It is the
 * one thing that deletes from a server.
 *
 * consumer is an app's key for mail it takes for itself
 * ('af.receipts', AbstractApp::mailConsumers()): each email that
 * arrives in a mailbox marked with one is handed to that app first,
 * and what it takes need not show in the Inbox. Empty for every
 * other mailbox.
 *
 * A row is trashed when its mailbox is disconnected and kept while
 * the Messages log names it, so a send in the log can always say
 * which mailbox it left through. An address is not unique for that
 * reason: Mail\Mailboxes holds one live row an address.
 */
final class MailboxTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'mailboxes'; }

    protected function schema(): string
    {
        return "
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            address        VARCHAR(255) NOT NULL,
            display_name   VARCHAR(255) NULL,
            source         ENUM('host','external') NOT NULL DEFAULT 'external',
            host_adapter   VARCHAR(20) NULL,

            smtp_host      VARCHAR(255) NOT NULL,
            smtp_port      SMALLINT UNSIGNED NOT NULL DEFAULT 465,
            smtp_security  ENUM('implicit','starttls') NOT NULL DEFAULT 'implicit',
            tls_name       VARCHAR(255) NULL,
            username       VARCHAR(255) NOT NULL,
            password       TEXT NULL,

            status         ENUM('active','error') NOT NULL DEFAULT 'active',
            last_error     TEXT NULL,

            imap_host      VARCHAR(255) NULL,
            imap_port      SMALLINT UNSIGNED NULL,
            imap_security  ENUM('implicit','starttls') NULL,
            read_since     DATETIME NULL,
            last_synced_at DATETIME NULL,
            sync_error     TEXT NULL,
            sync_after     DATETIME NULL,

            kind           ENUM('shared','personal') NOT NULL DEFAULT 'shared',
            user_id        BIGINT UNSIGNED NULL,
            sent_copy      ENUM('append','server') NOT NULL DEFAULT 'append',
            signature      TEXT NULL,
            auto_clean_months TINYINT UNSIGNED NOT NULL DEFAULT 0,
            opened_by      BIGINT UNSIGNED NULL,
            opened_at      DATETIME NULL,
            consumer       VARCHAR(40) NULL,

            created_by     BIGINT UNSIGNED NULL,
            created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at     DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_address (address),
            INDEX idx_user    (user_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mailbox_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');

        // A holder whose account is deleted leaves the mailbox
        // waiting for a new one, never deleted with them.
        static::addFk($wpdb, $table, 'fk_mailbox_user',
            'user_id', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_mailbox_opened_by',
            'opened_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
