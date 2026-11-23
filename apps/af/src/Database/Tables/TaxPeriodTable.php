<?php
// src/Database/Tables/TaxPeriodTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A filing period for one agency (modules/taxes.md 3 and 5, ERD.md
 * table 29). The figures (collected, adjustments, carried and the
 * breakdown: total sales and each part's taxable sales and tax)
 * freeze at filing from the journal, which stays the truth; an open
 * period's are read live. One payment per period: paid is its
 * amount, paid_on its date, paid_from_account_id the paying account
 * (NULL posts to Undeposited Funds), difference what was paid beyond
 * the net due (negative for less) and difference_account_id where
 * that posts. filed_on is the day the person says the return was
 * filed; filed_at and paid_at are when each was marked. Never a draft
 * and never trashed. One period per agency per start.
 */
final class TaxPeriodTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'tax_periods'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            agency_id             BIGINT UNSIGNED NOT NULL,
            period_start          DATE NOT NULL,
            period_end            DATE NOT NULL,
            due_on                DATE NOT NULL,
            collected             DECIMAL(14,2) NULL,
            adjustments           DECIMAL(14,2) NULL,
            carried               DECIMAL(14,2) NULL,
            breakdown             JSON NULL,
            paid                  DECIMAL(14,2) NULL,
            difference            DECIMAL(14,2) NULL,
            difference_account_id BIGINT UNSIGNED NULL,
            status                ENUM('open','filed','paid') NOT NULL DEFAULT 'open',
            filed_on              DATE NULL,
            filed_at              DATETIME NULL,
            filed_by              BIGINT UNSIGNED NULL,
            paid_on               DATE NULL,
            paid_at               DATETIME NULL,
            paid_from_account_id  BIGINT UNSIGNED NULL,
            method                ENUM('check','ach','card','cash','other') NULL,
            reference             VARCHAR(100) NULL,
            payment_entry_id      BIGINT UNSIGNED NULL,
            confirmation          VARCHAR(100) NULL,
            notes                 TEXT NULL,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_agency_period (agency_id, period_start),
            INDEX idx_due    (due_on),
            INDEX idx_status (status)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_tax_period_agency',
            'agency_id', TaxAgencyTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_tax_period_filed_by',
            'filed_by', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_tax_period_entry',
            'payment_entry_id', JournalEntryTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_tax_period_paid_from',
            'paid_from_account_id', AccountTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_tax_period_difference',
            'difference_account_id', AccountTable::tableName(), 'id', 'SET NULL');
    }
}
