<?php
// src/Database/Tables/CorrespondentTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * The address book (MAIL.md, Parts 9 and 11): the people the business
 * writes to who are no client, a supplier, the accountant, anyone.
 * One row to a person, and one person to an address.
 *
 * email is lower case and unique over every row, a trashed one
 * included, so a person written to again after being trashed is
 * restored and never made a second time. It is empty only on a draft,
 * the row Add New makes, which its address promotes; the index lets
 * any number of rows hold no address. source says who made the row:
 * hand for one a person added, auto for one Works added when an email
 * was sent to an address nobody answered for. last_written_at is the
 * last time an email went to the address. created_by is the person
 * who added the row, or whose send did, and is emptied when their
 * account goes.
 */
final class CorrespondentTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'correspondents'; }

    protected function schema(): string
    {
        return "
            id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name             VARCHAR(255) NULL,
            email            VARCHAR(191) NULL,
            phone            VARCHAR(50) NULL,
            company          VARCHAR(255) NULL,
            kind             ENUM('supplier','partner','other') NOT NULL DEFAULT 'other',
            note             TEXT NULL,
            source           ENUM('hand','auto') NOT NULL DEFAULT 'hand',
            draft            TINYINT(1) NOT NULL DEFAULT 0,
            last_written_at  DATETIME NULL,
            created_by       BIGINT UNSIGNED NULL,

            created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at       DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_email (email),
            INDEX idx_name (name),
            INDEX idx_draft (draft),
            INDEX idx_deleted (deleted_at),
            INDEX idx_created_by (created_by)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_correspondent_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
