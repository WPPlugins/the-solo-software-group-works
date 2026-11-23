<?php
// src/Database/Tables/TaxAgencyTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Who sales tax is paid to (modules/taxes.md 3, ERD.md table 2).
 * cadence and due_day drive the filing periods the Taxes module
 * materialises. liability_account_id is the agency's own sub-account
 * of Sales Tax Payable, created with the agency and written by
 * TaxService alone; each part copies it, which is what the poster
 * reads. Never a draft and never trashed: archived_at is the end.
 * Created with the ledger because tax_rate_components keys it.
 */
final class TaxAgencyTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'tax_agencies'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name            VARCHAR(150) NOT NULL,
            cadence         ENUM('monthly','quarterly','annually') NOT NULL DEFAULT 'quarterly',
            due_day         TINYINT UNSIGNED NOT NULL DEFAULT 20,
            registration    VARCHAR(100) NULL,
            portal_url      VARCHAR(500) NULL,
            notes           TEXT NULL,
            liability_account_id  BIGINT UNSIGNED NULL,
            archived_at     DATETIME NULL,

            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_archived (archived_at),
            INDEX idx_account  (liability_account_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_tax_agency_account',
            'liability_account_id', AccountTable::tableName(), 'id', 'SET NULL');
    }
}
