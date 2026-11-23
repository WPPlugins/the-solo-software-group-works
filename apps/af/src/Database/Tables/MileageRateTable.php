<?php
// src/Database/Tables/MileageRateTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * The standard mileage rate by tax year, in cents a mile, seeded with
 * the published figure and editable on the Accounting tab
 * (modules/expenses.md 14, ERD.md table 20). A mid-year change is a
 * second row with its own effective_from, which is unique; a trip
 * takes the row with the latest effective_from on or before its date.
 * source tells a seeded row from one a person entered, which no later
 * seed overwrites.
 */
final class MileageRateTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'mileage_rates'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tax_year        SMALLINT UNSIGNED NOT NULL,
            effective_from  DATE NOT NULL,
            cents_per_mile  DECIMAL(6,2) NOT NULL,
            source          ENUM('seed','user') NOT NULL DEFAULT 'seed',

            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_effective (effective_from),
            INDEX idx_year             (tax_year)";
    }
}
