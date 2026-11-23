<?php
// src/Database/Tables/BankRuleTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A rule the business taught Books (modules/banking.md 3 and 5, ERD.md
 * table 26): a pattern tested against a line's payee and normalised
 * description, a direction and optional amount bounds, and what it
 * does, a category with its vendor and job, a transfer to another
 * account, or an exclusion. A NULL bank_account_id applies to every
 * account. The rule editor creates the row before its pattern is
 * typed, so pattern defaults to '' while the rule is a draft; a rule
 * deactivates rather than trashes, and Delete is a Works Manager's
 * hard delete that leaves the lines it applied to as they are, which
 * is why the lines key it by a plain column.
 */
final class BankRuleTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bank_rules'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_account_id     BIGINT UNSIGNED NULL,
            pattern             VARCHAR(255) NOT NULL DEFAULT '',
            match_kind          ENUM('exact','prefix','contains','regex') NOT NULL DEFAULT 'contains',
            direction           ENUM('any','in','out') NOT NULL DEFAULT 'any',
            amount_min          DECIMAL(14,2) NULL,
            amount_max          DECIMAL(14,2) NULL,
            account_id          BIGINT UNSIGNED NULL,
            vendor_id           BIGINT UNSIGNED NULL,
            job_ref             BIGINT UNSIGNED NULL,
            action              ENUM('categorise','transfer','exclude') NOT NULL DEFAULT 'categorise',
            transfer_account_id BIGINT UNSIGNED NULL,
            source              ENUM('user','assistant') NOT NULL DEFAULT 'user',
            priority            INT NOT NULL DEFAULT 0,
            hit_count           INT UNSIGNED NOT NULL DEFAULT 0,
            last_hit_at         DATETIME NULL,
            active              TINYINT(1) NOT NULL DEFAULT 1,
            draft               TINYINT(1) NOT NULL DEFAULT 1,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_bank_account    (bank_account_id),
            INDEX idx_active_priority (active, priority),
            INDEX idx_draft           (draft)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bank_rule_bank_account',
            'bank_account_id', BankAccountTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bank_rule_account',
            'account_id', AccountTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bank_rule_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_bank_rule_transfer_account',
            'transfer_account_id', AccountTable::tableName(), 'id', 'SET NULL');
    }
}
