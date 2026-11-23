<?php
// src/Database/Tables/ImportFormatTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * The column mapping for one file shape (modules/banking.md 3, ERD.md
 * table 23): an artifact, one row per account and header signature,
 * the signature being the sha1 of the normalised header row, the
 * column count and the delimiter (HeaderSignature). mapping holds the
 * column roles as JSON; sign_rule says how a line's sign is read. A
 * row with no account applies to any file with the signature, which
 * is how an account is detected from a file. Written once by the
 * column form or by Looks right, deleted from the Banking tab, never
 * trashed.
 */
final class ImportFormatTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'import_formats'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_account_id   BIGINT UNSIGNED NULL,
            signature         CHAR(40) NOT NULL,
            label             VARCHAR(150) NULL,
            mapping           JSON NOT NULL,
            date_format       VARCHAR(30) NULL,
            sign_rule         ENUM('in_positive','debits_minus','debit_credit') NOT NULL DEFAULT 'in_positive',
            header_rows       TINYINT UNSIGNED NOT NULL DEFAULT 1,
            delimiter         CHAR(1) NULL,
            source            ENUM('user','assistant') NOT NULL DEFAULT 'user',
            use_count         INT UNSIGNED NOT NULL DEFAULT 0,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_account_signature (bank_account_id, signature)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_import_format_account',
            'bank_account_id', BankAccountTable::tableName(), 'id', 'SET NULL');
    }
}
