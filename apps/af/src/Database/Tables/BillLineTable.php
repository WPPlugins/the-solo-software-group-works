<?php
// src/Database/Tables/BillLineTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * One expense or cost account of a bill with its amount (ERD.md table
 * 12). A line may carry a quantity and a rate behind the Qty x rate
 * toggle, the invoice line's behaviour, so use_quantity_rate says
 * which figure the person typed (modules/expenses.md 4; added to the
 * ERD on 6 November 2026). A billable line carries the job and, once
 * billed, the CRM line it became, by reference with no key. The
 * account is a plain column: an account with lines archives and never
 * deletes, and the editor refuses an archived one by name. deleted_at
 * is core's line-item machinery's: a removed line is soft-deleted so
 * the editor's undo can bring it back (AbstractLineItemHandler), as
 * the CRM's line tables carry it.
 */
final class BillLineTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bill_lines'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bill_id           BIGINT UNSIGNED NOT NULL,
            account_id        BIGINT UNSIGNED NOT NULL,
            description       VARCHAR(255) NULL,
            use_quantity_rate TINYINT(1) NOT NULL DEFAULT 0,
            quantity          DECIMAL(10,2) NOT NULL DEFAULT 1.00,
            rate              DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            amount            DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            client_ref        BIGINT UNSIGNED NULL,
            job_ref           BIGINT UNSIGNED NULL,
            billable          TINYINT(1) NOT NULL DEFAULT 0,
            markup_percent    DECIMAL(5,2) NULL,
            billed_line_ref   BIGINT UNSIGNED NULL,
            billed_at         DATETIME NULL,
            sort_order        INT NOT NULL DEFAULT 0,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at        DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_bill     (bill_id),
            INDEX idx_account  (account_id),
            INDEX idx_job      (job_ref),
            INDEX idx_billable (billable, billed_line_ref),
            INDEX idx_deleted  (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_bill_line_bill',
            'bill_id', BillTable::tableName(), 'id', 'CASCADE');
    }
}
