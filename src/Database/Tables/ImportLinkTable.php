<?php
// src/Database/Tables/ImportLinkTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * The record of a move (MOVE.md, The record): one row for every
 * customer, vendor, item, invoice, bill and credit another product's
 * file held and the Works record it became, and for every credit a
 * person chose to leave out. A card asks it before it asks anything
 * else, which is why a file dropped twice adds nothing twice.
 *
 * The row is known by its source, its list and the md5 of its folded
 * name (Move\Fold): the three columns as text would pass the index
 * length older MySQL allows. target_type and target_id name a record
 * of any app, the way files and the activity log name theirs, so the
 * table keys to no app's table. external_name is emptied when the
 * record is deleted for good; the key stays, so the row is not
 * brought in again unless the person asks.
 */
final class ImportLinkTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'import_links'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source          VARCHAR(40) NOT NULL,
            list            VARCHAR(40) NOT NULL,
            external_key    CHAR(32) NOT NULL,
            external_name   VARCHAR(255) NOT NULL DEFAULT '',
            target_type     VARCHAR(100) NOT NULL,
            target_id       BIGINT UNSIGNED NOT NULL,
            outcome         ENUM('created','linked','left') NOT NULL,
            fingerprint     CHAR(32) NOT NULL,
            carried         TEXT NULL,
            run_token       VARCHAR(64) NULL,
            created_by      BIGINT UNSIGNED NULL,

            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_source_list_key (source, list, external_key),
            INDEX idx_target (target_type, target_id),
            INDEX idx_run    (run_token)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_import_link_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
