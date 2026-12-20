<?php
// src/Database/Tables/MailAddressTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * What Works knows of one email address, whoever it belongs to
 * (MAIL.md, Parts 8 and 9). A row is made the first time there is
 * something to remember about an address, never for every address
 * Works sees. Today that is one thing: email to it bounced.
 *
 * address is lower case and unique. bounced_at and bounce_reason are
 * set together by a bounce that says the address itself is dead, and
 * emptied together by Try again on the record or by mail arriving
 * from the address, which proves it lives. While they are set no
 * automatic email is sent to the address (Mail\Bounces).
 *
 * verdict is what a person said of the address, and set_by who said
 * it (MAIL.md, Part 12, The judgment): not_customer sends its mail to
 * Other from then on, blocked sends it to Spam. Empty for an address
 * nobody has judged.
 *
 * auto_replied_at is when the after-hours reply last answered the
 * address (MAIL.md, Part 14; Mail\AfterHours), which holds it to one
 * a day.
 */
final class MailAddressTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'mail_addresses'; }

    protected function schema(): string
    {
        return "
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            address        VARCHAR(191) NOT NULL,
            bounced_at     DATETIME NULL,
            bounce_reason  TEXT NULL,
            verdict        ENUM('not_customer','blocked') NULL,
            set_by         BIGINT UNSIGNED NULL,
            auto_replied_at DATETIME NULL,

            created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_address (address)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_mail_address_set_by',
            'set_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
