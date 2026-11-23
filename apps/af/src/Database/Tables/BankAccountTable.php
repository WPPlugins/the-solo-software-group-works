<?php
// src/Database/Tables/BankAccountTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A bank, card or cash account the business keeps, or the processor
 * row on Stripe Clearing (modules/banking.md 3, ERD.md table 22): one
 * row behind one ledger account, with the source its lines arrive
 * from, how far the bank's record reaches (imported_through) and when
 * the next statement is due (statement_due_on, which the nudge reads).
 * The account page creates the row before the nickname is typed, so
 * it is a draft with account_id NULL until it promotes and
 * BankingService::ensureLedgerAccount() creates the ledger account;
 * idx_account holds one row per ledger account after that. A direct
 * source's key lives in source_config through Crypt; nothing here
 * ever holds a bank login, a full account number or a feed token,
 * and last4 is display only. An account archives and is never
 * trashed, so there is no deleted_at.
 */
final class BankAccountTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'bank_accounts'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            account_id        BIGINT UNSIGNED NULL,
            nickname          VARCHAR(100) NOT NULL DEFAULT '',
            institution       VARCHAR(150) NULL,
            kind              ENUM('checking','savings','card','cash','processor','other') NOT NULL DEFAULT 'checking',
            last4             CHAR(4) NULL,
            currency          CHAR(3) NOT NULL,
            sign_in_url       VARCHAR(255) NULL,
            source            VARCHAR(40) NOT NULL DEFAULT 'file',
            source_config     TEXT NULL,
            source_cursor     VARCHAR(255) NULL,
            import_cadence    ENUM('weekly','monthly','none') NOT NULL DEFAULT 'monthly',
            imported_through  DATE NULL,
            statement_due_on  DATE NULL,
            last_import_at    DATETIME NULL,
            last_pull_at      DATETIME NULL,
            last_pull_error   VARCHAR(255) NULL,
            archived_at       DATETIME NULL,
            draft             TINYINT(1) NOT NULL DEFAULT 1,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_account (account_id),
            INDEX idx_source         (source),
            INDEX idx_due            (statement_due_on),
            INDEX idx_draft          (draft)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        // Never reached: AccountRepository::hardDelete() throws, so a
        // ledger account with a bank row behind it archives instead.
        static::addFk($wpdb, $table, 'fk_af_bank_account_account',
            'account_id', AccountTable::tableName(), 'id', 'CASCADE');
    }
}
