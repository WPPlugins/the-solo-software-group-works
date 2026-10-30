<?php
// src/Database/Tables/FilesTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/** Polymorphic file attachments via attachable_type + attachable_id. */
final class FilesTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'files'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            attachable_type   VARCHAR(100) NOT NULL,
            attachable_id     BIGINT UNSIGNED NOT NULL,
            attachment_id     BIGINT UNSIGNED NOT NULL,
            file_name         VARCHAR(255) NOT NULL,
            title             VARCHAR(255) NULL,
            description       TEXT NULL,
            file_url          VARCHAR(500) NOT NULL,
            file_type         VARCHAR(100) NOT NULL,
            file_size         BIGINT UNSIGNED NOT NULL,
            upload_dir        VARCHAR(50) NOT NULL DEFAULT 'general',
            access_token      VARCHAR(64) NULL,
            uploaded_by       BIGINT UNSIGNED NULL,
            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at        DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE KEY uniq_access_token (access_token),
            INDEX idx_attachable    (attachable_type, attachable_id),
            INDEX idx_attachment_id (attachment_id),
            INDEX idx_upload_dir    (upload_dir)";
    }
}
