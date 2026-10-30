<?php
// src/Database/Tables/CompanyRelationTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/** Many-to-many typed relationships between commercial clients. */
final class CompanyRelationTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'company_relations'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            client_id         BIGINT UNSIGNED NOT NULL,
            related_client_id BIGINT UNSIGNED NOT NULL,
            relation_type     ENUM('parent','subsidiary','subcontractor','sister','partner','vendor','other') NOT NULL DEFAULT 'other',

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX uq_relation (client_id, related_client_id),
            INDEX idx_client  (client_id),
            INDEX idx_related (related_client_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        $clients = ClientTable::tableName();

        static::addFk($wpdb, $table, 'fk_comprel_client',
            'client_id', $clients, 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_comprel_related',
            'related_client_id', $clients, 'id', 'CASCADE');
    }
}
