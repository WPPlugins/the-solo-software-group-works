<?php
// src/Database/Tables/InvoiceLineItemTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Invoice line items. Supports qty * rate and carry-forward for recurring.
 *
 * Per-line tax (CRM_V2.md, section 11): a line is taxable or not, and
 * keeps the rate it was charged, the amount it was taxed on (its
 * amount less its share of the discount), its share of the invoice's
 * tax and the named rate's key (no foreign key across apps). line_kind
 * is text for a typed line, late_fee for the late fee task's,
 * billable for a line made from a Books expense and carry_forward
 * for the Previous Balance line a recurring cycle carries; a VARCHAR,
 * the way CalendarEntry stores kind, so dbDelta never alters an enum.
 *
 * A carry_forward line names the invoice whose balance it carries in
 * carried_from_id, which is the one record of the relation: the
 * invoice's own carried_forward and carried_into_id are settled from
 * it (InvoiceCarryForward; BILLING_WORKFLOW.md, Carry-forward).
 *
 * library_item_id names the item a line was picked from (CRM_V2.md,
 * section 12), NULL on a typed line. The line keeps its own title
 * and figures; ItemTable adds the key, being created after this
 * table.
 */
final class InvoiceLineItemTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'invoice_line_items'; }

    protected function schema(): string
    {
        return "
            id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id         BIGINT UNSIGNED NOT NULL,
            title              VARCHAR(255) NOT NULL,
            description        TEXT NULL,
            quantity           DECIMAL(10,2) NULL,
            rate               DECIMAL(10,2) NULL,
            use_quantity_rate  TINYINT(1) NOT NULL DEFAULT 0,
            amount             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            rate_basis         ENUM('flat','per_visit','per_period') NOT NULL DEFAULT 'flat',
            taxable            TINYINT(1) NOT NULL DEFAULT 1,
            tax_rate           DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
            tax_amount         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            tax_base           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            tax_rate_ref       VARCHAR(64) NULL,
            line_kind          VARCHAR(20) NOT NULL DEFAULT 'text',
            is_carry_forward   TINYINT(1) NOT NULL DEFAULT 0,
            carried_from_id    BIGINT UNSIGNED NULL,
            visible            TINYINT(1) NOT NULL DEFAULT 1,
            sort_order         INT NOT NULL DEFAULT 0,
            source_proposal_id BIGINT UNSIGNED NULL,
            library_item_id    BIGINT UNSIGNED NULL,

            created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at         DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_invoice  (invoice_id),
            INDEX idx_sort     (sort_order),
            INDEX idx_carried_from (carried_from_id),
            INDEX idx_library_item (library_item_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_inv_line_item_invoice',
            'invoice_id', InvoiceTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_inv_line_item_carried_from',
            'carried_from_id', InvoiceTable::tableName(), 'id', 'SET NULL');
    }
}
