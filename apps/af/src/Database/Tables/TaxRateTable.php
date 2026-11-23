<?php
// src/Database/Tables/TaxRateTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A named rate the invoice editor shows as one name and one
 * percentage (TAX.md 1, ERD.md table 3). ref is the stable key the
 * CRM stores in tax_rate_ref on lines and clients, so an id change
 * never reaches a CRM row; percent is the sum of the components
 * effective today, cached on write.
 */
final class TaxRateTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'tax_rates'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ref             VARCHAR(64) NOT NULL,
            name            VARCHAR(100) NOT NULL,
            percent         DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
            is_default      TINYINT(1) NOT NULL DEFAULT 0,
            archived_at     DATETIME NULL,

            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_ref (ref),
            INDEX idx_default    (is_default)";
    }
}
