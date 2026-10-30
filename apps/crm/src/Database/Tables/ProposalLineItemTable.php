<?php
// src/Database/Tables/ProposalLineItemTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/** Proposal line items. Supports optional items and qty * rate entry. */
final class ProposalLineItemTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'proposal_line_items'; }

    protected function schema(): string
    {
        return "
            id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            proposal_id        BIGINT UNSIGNED NOT NULL,
            title              VARCHAR(255) NOT NULL,
            description        TEXT NULL,
            quantity           DECIMAL(10,2) NULL,
            rate               DECIMAL(10,2) NULL,
            use_quantity_rate  TINYINT(1) NOT NULL DEFAULT 0,
            amount             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            rate_basis         ENUM('flat','per_visit','per_period') NOT NULL DEFAULT 'flat',
            is_optional        TINYINT(1) NOT NULL DEFAULT 0,
            client_selected    TINYINT(1) NOT NULL DEFAULT 1,
            visible            TINYINT(1) NOT NULL DEFAULT 1,
            change_role        ENUM('carried','added','removed') NULL DEFAULT NULL,
            sort_order         INT NOT NULL DEFAULT 0,

            created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at         DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_proposal (proposal_id),
            INDEX idx_sort     (sort_order)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_line_item_proposal',
            'proposal_id', ProposalTable::tableName(), 'id', 'CASCADE');
    }
}
