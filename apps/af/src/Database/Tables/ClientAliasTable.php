<?php
// src/Database/Tables/ClientAliasTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A merged CRM client and the one that survived it (LEDGER.md 3.2,
 * ERD.md table 10). Lines are never rewritten, so reports read a
 * merged client's lines under the surviving one through this map.
 * Append-only; both columns hold CRM ids with no key.
 */
final class ClientAliasTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'client_alias'; }

    protected function schema(): string
    {
        return "
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            merged_client_ref     BIGINT UNSIGNED NOT NULL,
            surviving_client_ref  BIGINT UNSIGNED NOT NULL,
            merged_at             DATETIME NOT NULL,
            created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_merged (merged_client_ref),
            INDEX idx_surviving     (surviving_client_ref)";
    }
}
