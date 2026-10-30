<?php
// src/Database/Tables/AddressTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Polymorphic addresses. client_id for client-owned,
 * owner_id + owner_type for jobs/invoices/etc.
 */
final class AddressTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'addresses'; }

    protected function schema(): string
    {
        return "
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            client_id   BIGINT UNSIGNED NULL,
            owner_id    BIGINT UNSIGNED NULL,
            owner_type  VARCHAR(50) NULL,
            roles       JSON NULL,
            street      VARCHAR(255) NULL,
            street_2    VARCHAR(255) NULL,
            city        VARCHAR(100) NULL,
            state       VARCHAR(100) NULL,
            zip         VARCHAR(20) NULL,
            country     VARCHAR(100) NULL DEFAULT 'US',
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at  DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_client_id (client_id),
            INDEX idx_owner     (owner_id, owner_type)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_address_client',
            'client_id', ClientTable::tableName(), 'id', 'SET NULL');
    }
}
