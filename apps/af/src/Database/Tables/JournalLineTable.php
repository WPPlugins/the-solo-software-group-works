<?php
// src/Database/Tables/JournalLineTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * One account, one side and the dimensions of a journal entry
 * (LEDGER.md 3.1, ERD.md table 7). client_ref, job_ref and item_ref
 * hold CRM ids with no key, as every Books reference to a CRM record
 * does. account_id is a plain column: an account with lines is
 * archived, never deleted, and neither CASCADE nor SET NULL is right
 * for an immutable line. tax_base is the amount a tax line's tax was
 * charged on, or returned on for a debit, and NULL on every line that
 * is not tax, so a filing period's taxable sales are read from the
 * journal (modules/taxes.md 3). doc_type and doc_id name the document
 * a line on Accounts Receivable or Accounts Payable belongs to, in
 * the postings table's vocabulary ('invoice' with the CRM's id,
 * 'bill' or 'expense' with Books' own) and with no key; NULL on
 * every other line and on a leg posted by hand. An aging as of any
 * date and the cash view are sums over them (modules/reports.md 3).
 * Written with its entry in one transaction and never updated, so
 * there are no timestamps; the one later write is a document's name
 * into a line that has none (JournalLineRepository::nameDocument()).
 */
final class JournalLineTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'journal_lines'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            entry_id          BIGINT UNSIGNED NOT NULL,
            account_id        BIGINT UNSIGNED NOT NULL,
            debit             DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            credit            DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            description       VARCHAR(255) NULL,
            client_ref        BIGINT UNSIGNED NULL,
            job_ref           BIGINT UNSIGNED NULL,
            item_ref          BIGINT UNSIGNED NULL,
            vendor_id         BIGINT UNSIGNED NULL,
            tax_component_id  BIGINT UNSIGNED NULL,
            tax_base          DECIMAL(14,2) NULL,
            doc_type          VARCHAR(40) NULL,
            doc_id            BIGINT UNSIGNED NULL,
            sort_order        INT NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            INDEX idx_entry   (entry_id),
            INDEX idx_account (account_id),
            INDEX idx_client  (client_ref),
            INDEX idx_job     (job_ref),
            INDEX idx_item    (item_ref),
            INDEX idx_doc     (doc_type, doc_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_journal_line_entry',
            'entry_id', JournalEntryTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_af_journal_line_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_journal_line_component',
            'tax_component_id', TaxRateComponentTable::tableName(), 'id', 'SET NULL');
    }
}
