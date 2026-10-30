<?php
// src/Database/Tables/PresetTaskTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/** Task templates, snapshot-copied to JobTask rows on preset apply. */
final class PresetTaskTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'preset_tasks'; }

    protected function schema(): string
    {
        return "
            id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            preset_id    BIGINT UNSIGNED NOT NULL,
            title        VARCHAR(255) NULL,
            description  TEXT NULL,
            sort_order   INT NOT NULL DEFAULT 0,
            created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at   DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_preset   (preset_id),
            INDEX idx_sort     (sort_order)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_ptask_preset',
            'preset_id', PresetTable::tableName(), 'id', 'CASCADE');
    }
}
