<?php
// src/Database/Tables/PromoCodeTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Promo codes. Status is partially computed: DB stores
 * active/disabled, expired/exhausted derived at runtime.
 */
final class PromoCodeTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'promo_codes'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code            VARCHAR(50) NOT NULL,
            type            ENUM('percent','flat') NOT NULL DEFAULT 'percent',
            amount          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            max_uses        INT UNSIGNED NULL,
            current_uses    INT UNSIGNED NOT NULL DEFAULT 0,
            expires_at      DATETIME NULL,
            status          ENUM('active','disabled') NOT NULL DEFAULT 'active',
            description     TEXT NULL,
            generated_by    VARCHAR(64) NULL,

            prepared_by     BIGINT UNSIGNED NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at      DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_code       (code),
            INDEX idx_status            (status),
            INDEX idx_expires           (expires_at),
            INDEX idx_created           (created_at),
            INDEX idx_generated_by      (generated_by)";
    }
}
