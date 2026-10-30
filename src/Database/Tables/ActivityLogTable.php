<?php
// src/Database/Tables/ActivityLogTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Polymorphic activity log. No FKs since loggable_type
 * spans multiple tables.
 */
final class ActivityLogTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'activity_log'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            loggable_type   VARCHAR(100) NOT NULL,
            loggable_id     BIGINT UNSIGNED NOT NULL,
            action          VARCHAR(50) NOT NULL,
            description     VARCHAR(500) NULL,
            actor_type      ENUM('admin','client','system') NOT NULL DEFAULT 'system',
            actor_id        BIGINT UNSIGNED NULL,
            ip_address      VARCHAR(45) NULL,
            meta_json       JSON NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_loggable (loggable_type, loggable_id),
            INDEX idx_action   (action),
            INDEX idx_actor    (actor_type, actor_id),
            INDEX idx_created  (created_at)";
    }
}
