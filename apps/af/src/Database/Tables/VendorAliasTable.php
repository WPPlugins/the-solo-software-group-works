<?php
// src/Database/Tables/VendorAliasTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * An artifact (core GLOSSARY.md): a payee string as a receipt, a card
 * or a bank statement wrote it, pointed at the vendor it means
 * (modules/vendors.md 3, ERD.md table 16). VendorResolver matches
 * these in code, exact then prefix then contains, before any model is
 * asked; one string points at one vendor, which the unique key on the
 * pattern and its kind holds. A vendor's aliases go with it, so the
 * key cascades.
 */
final class VendorAliasTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'vendor_aliases'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            pattern       VARCHAR(255) NOT NULL,
            match_kind    ENUM('exact','prefix','contains') NOT NULL DEFAULT 'exact',
            vendor_id     BIGINT UNSIGNED NOT NULL,
            source        ENUM('user','assistant','import') NOT NULL DEFAULT 'user',
            hit_count     INT UNSIGNED NOT NULL DEFAULT 0,
            last_hit_at   DATETIME NULL,

            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_pattern (pattern, match_kind),
            INDEX idx_vendor         (vendor_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_vendor_alias_vendor',
            'vendor_id', VendorTable::tableName(), 'id', 'CASCADE');
    }
}
