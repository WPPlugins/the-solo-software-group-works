<?php
// src/Database/Tables/ItemTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * The catalog of things the business sells (CRM_V2.md, section 12):
 * a name, what kind of thing it is, the rate it usually goes for and
 * the unit that rate is for. A line of an invoice, a proposal or a
 * preset may name an item in library_item_id, and the line keeps its
 * own text and figures, so an item is where a line starts and never
 * what it is held to.
 *
 * rate_basis is the line tables' own column, so picking an item sets
 * a line's basis without a translation. default_rate is NULL for a
 * thing priced on the day. active takes an item out of the picker
 * and leaves every line that names it alone. Books maps an item to
 * an account in a table of its own, keyed by this id with no key
 * across apps.
 */
final class ItemTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'items'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name          VARCHAR(150) NOT NULL DEFAULT '',
            description   TEXT NULL,
            kind          ENUM('service','product') NOT NULL DEFAULT 'service',
            unit          VARCHAR(30) NULL,
            default_rate  DECIMAL(12,2) NULL,
            rate_basis    ENUM('flat','per_visit','per_period') NOT NULL DEFAULT 'flat',
            taxable       TINYINT(1) NOT NULL DEFAULT 1,
            active        TINYINT(1) NOT NULL DEFAULT 1,
            sort_order    INT NOT NULL DEFAULT 0,

            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at    DATETIME NULL,
            draft         TINYINT(1) NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            INDEX idx_name       (name),
            INDEX idx_active     (active),
            INDEX idx_deleted_at (deleted_at),
            INDEX idx_draft      (draft)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        // The three line tables' keys to this one. The registry
        // creates them first, and a key cannot point at a table that
        // does not exist yet, so they are added here, as JobTable adds
        // the proposals table's key to jobs. An item hard-deleted
        // leaves its lines as typed lines.
        static::addFk($wpdb, InvoiceLineItemTable::tableName(), 'fk_inv_line_item_library_item',
            'library_item_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, ProposalLineItemTable::tableName(), 'fk_line_item_library_item',
            'library_item_id', $table, 'id', 'SET NULL');

        static::addFk($wpdb, PresetLineItemTable::tableName(), 'fk_preset_line_item_library_item',
            'library_item_id', $table, 'id', 'SET NULL');
    }
}
