<?php
// src/Database/Tables/MailboxTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * A business mailbox Works signs in to, to send (MAIL.md, Parts 4
 * and 9). source says whether the mailbox is at the web host or
 * somewhere else, and host_adapter names the adapter that made it
 * at the host, where one did. tls_name is the name the server's
 * certificate is checked against, where the server answers under
 * another name than the one it is reached by; the check itself is
 * never off.
 *
 * password is what Crypt::encrypt() returns, never the password. No
 * page, log line or error is handed the column.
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

            created_by     BIGINT UNSIGNED NULL,
            created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at     DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_address (address)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mailbox_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
