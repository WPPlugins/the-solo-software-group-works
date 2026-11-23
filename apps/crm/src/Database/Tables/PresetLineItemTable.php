<?php
// src/Database/Tables/PresetLineItemTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Preset line items, snapshot-copied to target on apply. The tax
 * columns are the invoice line's (InvoiceLineItemTable); a preset's
 * line seeds the taxable switch of the line it becomes, and carries
 * the item it was picked from in library_item_id onto that line.
 */
final class PresetLineItemTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'preset_line_items'; }

    protected function schema(): string
    {
        return "
            id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            preset_id          BIGINT UNSIGNED NOT NULL,
            title              VARCHAR(255) NULL,
            description        TEXT NULL,
            quantity           DECIMAL(10,2) NULL,
            rate               DECIMAL(12,2) NULL,
            use_quantity_rate  TINYINT(1) NOT NULL DEFAULT 0,
            amount             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            rate_basis         ENUM('flat','per_visit','per_period') NOT NULL DEFAULT 'flat',
            taxable            TINYINT(1) NOT NULL DEFAULT 1,
            tax_rate           DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
            tax_amount         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            tax_base           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            tax_rate_ref       VARCHAR(64) NULL,
            line_kind          VARCHAR(20) NOT NULL DEFAULT 'text',
            sort_order         INT NOT NULL DEFAULT 0,
            library_item_id    BIGINT UNSIGNED NULL,

            created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at         DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_preset   (preset_id),
            INDEX idx_sort     (sort_order),
            INDEX idx_library_item (library_item_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_preset_line_item_preset',
            'preset_id', PresetTable::tableName(), 'id', 'CASCADE');
    }
}
