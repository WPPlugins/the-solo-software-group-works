<?php
// src/Database/Tables/AccountTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * The chart of accounts (LEDGER.md 1.3, ERD.md table 1). system_key
 * names the sixteen accounts the posting rules address, so a rename
 * never moves a posting; tax_line is the Schedule C line the account
 * reports to. An account with lines is archived, never deleted, which
 * is why journal_lines carries no key to it. The row the account page
 * creates is a draft until it has a name: the chart, the pickers and
 * the repository's reads skip drafts, and core's daily cleanup purges
 * one left unnamed; the presets' rows carry the DEFAULT 0.
 */
final class AccountTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'accounts'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code            VARCHAR(20) NULL,
            name            VARCHAR(255) NOT NULL,
            type            ENUM('asset','liability','equity','income','cost_of_sales','expense') NOT NULL,
            subtype         VARCHAR(30) NOT NULL,
            system_key      VARCHAR(40) NULL,
            parent_id       BIGINT UNSIGNED NULL,
            is_contra       TINYINT(1) NOT NULL DEFAULT 0,
            tax_line        VARCHAR(10) NULL,
            description     TEXT NULL,
            archived_at     DATETIME NULL,
            draft           TINYINT(1) NOT NULL DEFAULT 0,

            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_system_key (system_key),
            INDEX idx_type              (type),
            INDEX idx_parent            (parent_id),
            INDEX idx_draft             (draft)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_account_parent',
            'parent_id', static::tableName(), 'id', 'SET NULL');
    }
}
