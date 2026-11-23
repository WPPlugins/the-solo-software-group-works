<?php
// src/Database/Tables/AccountMappingTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * An account of another product's chart and what it is in Books
 * (modules/setup.md 3 and 5, ERD.md table 31): a QuickBooks account
 * against the Books account it stands for, or against nothing with
 * the reason it was skipped. It is the Chart of accounts card's
 * record in place of core's import links, since a mapping is also a
 * decision a person edits, and it is what every later card reads a
 * QuickBooks account name through: the opening balances, the
 * comparison, an item's income account.
 *
 * external_key is the md5 of the name folded (trimmed, its white
 * space single, in lower case), so the unique index stays inside the
 * length older MySQL allows. An account the card made is stored as a
 * map row to the account it made; "new account" is a choice on the
 * screen and never a stored state. Two external accounts may share
 * one account_id. A deleted Books account clears the column, and the
 * row then reads as not yet mapped.
 */
final class AccountMappingTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'account_mappings'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source            VARCHAR(40) NOT NULL,
            external_key      CHAR(32) NOT NULL,
            external_name     VARCHAR(255) NOT NULL,
            external_code     VARCHAR(50) NULL,
            external_type     VARCHAR(60) NULL,
            external_detail   VARCHAR(100) NULL,
            action            ENUM('map','skip') NOT NULL DEFAULT 'map',
            account_id        BIGINT UNSIGNED NULL,
            reason            VARCHAR(255) NULL,
            origin            ENUM('user','assistant') NOT NULL DEFAULT 'user',

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_source_key (source, external_key),
            INDEX idx_account (account_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_account_mapping_account',
            'account_id', AccountTable::tableName(), 'id', 'SET NULL');
    }
}
