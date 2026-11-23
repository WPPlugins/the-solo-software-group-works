<?php
// src/Database/Tables/TaxRateComponentTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * One row per agency share of a named rate, with the dates it
 * applies (TAX.md 1 and 7, ERD.md table 4). A percentage change
 * closes the old row and opens a new one, so a posting dated in
 * the past still finds the components that were in force.
 * liability_account_id is the agency's sub-account of tax_payable.
 */
final class TaxRateComponentTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'tax_rate_components'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            rate_id               BIGINT UNSIGNED NOT NULL,
            agency_id             BIGINT UNSIGNED NOT NULL,
            name                  VARCHAR(100) NOT NULL,
            percent               DECIMAL(7,4) NOT NULL,
            effective_from        DATE NOT NULL,
            effective_to          DATE NULL,
            liability_account_id  BIGINT UNSIGNED NULL,
            sort_order            INT NOT NULL DEFAULT 0,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_rate      (rate_id),
            INDEX idx_agency    (agency_id),
            INDEX idx_effective (effective_from, effective_to)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_tax_component_rate',
            'rate_id', TaxRateTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_tax_component_agency',
            'agency_id', TaxAgencyTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_tax_component_account',
            'liability_account_id', AccountTable::tableName(), 'id', 'SET NULL');
    }
}
