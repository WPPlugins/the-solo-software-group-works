<?php
// src/Database/Tables/VendorTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Someone the business pays (PAYABLES.md 1, ERD.md table 5). A vendor
 * carries its own six address columns rather than a row in the CRM's
 * address table, by the decision in core ARCHITECTURE.md (Addresses).
 * tax_id holds Crypt::encrypt() output and tax_id_last4 is what a
 * screen shows; user_id marks a staff member who fronts money and is
 * reimbursed through payables. Created with the ledger because
 * journal_lines keys it. email is indexed because Mail asks whose
 * every arriving email's address is (core's MAIL.md, Part 9, Changed
 * tables; Mail\VendorParties), as the CRM's clients are asked.
 */
final class VendorTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'vendors'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name                  VARCHAR(255) NOT NULL,
            contact_name          VARCHAR(150) NULL,
            email                 VARCHAR(255) NULL,
            phone                 VARCHAR(50) NULL,
            website               VARCHAR(255) NULL,
            street                VARCHAR(255) NULL,
            street_2              VARCHAR(255) NULL,
            city                  VARCHAR(100) NULL,
            state                 VARCHAR(100) NULL,
            zip                   VARCHAR(20) NULL,
            country               VARCHAR(100) NULL DEFAULT 'US',
            terms_days            SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            default_account_id    BIGINT UNSIGNED NULL,
            is_1099               TINYINT(1) NOT NULL DEFAULT 0,
            tax_id                TEXT NULL,
            tax_id_last4          CHAR(4) NULL,
            tax_id_kind           ENUM('ein','ssn') NULL,
            user_id               BIGINT UNSIGNED NULL,
            account_number        VARCHAR(100) NULL,
            notes                 TEXT NULL,
            draft                 TINYINT(1) NOT NULL DEFAULT 1,
            archived_at           DATETIME NULL,

            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at            DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_name    (name),
            INDEX idx_email   (email),
            INDEX idx_1099    (is_1099),
            INDEX idx_user    (user_id),
            INDEX idx_draft   (draft),
            INDEX idx_deleted (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_vendor_account',
            'default_account_id', AccountTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_vendor_user',
            'user_id', $wpdb->users, 'ID', 'SET NULL');
    }
}
