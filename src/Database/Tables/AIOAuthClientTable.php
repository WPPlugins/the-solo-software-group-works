<?php
// src/Database/Tables/AIOAuthClientTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * OAuth clients for AI app connections: one row per AI app that
 * has identified itself to this site, either by the client
 * metadata document it publishes (registration 'cimd', the
 * client_id is that document's URL), by registering itself
 * (registration 'dcr', the client_id is one this site minted), or
 * as one of the aliases the plugin ships for apps whose form asks
 * a person to type a client id (registration 'builtin').
 *
 * client_id_hash is the lookup key, so a 255-character URL never
 * sits in a unique index. vendor is which known app the row was
 * classified as from its hosts, never from what it declared; an
 * empty vendor is an app an administrator chose to allow.
 * dedupe_key folds the registrations a known app repeats on every
 * reconnect into one row. metadata is the cached document, good
 * until metadata_expires_at.
 */
final class AIOAuthClientTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'ai_oauth_clients'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            client_id           VARCHAR(255) NOT NULL,
            client_id_hash      CHAR(64) NOT NULL,
            registration        ENUM('cimd','dcr','builtin') NOT NULL DEFAULT 'cimd',
            vendor              VARCHAR(16) NOT NULL DEFAULT '',
            dedupe_key          CHAR(64) NULL,
            client_name         VARCHAR(100) NOT NULL DEFAULT '',
            client_uri          VARCHAR(255) NULL,
            redirect_uris       TEXT NOT NULL,
            grant_types         VARCHAR(255) NULL,
            metadata            TEXT NULL,
            metadata_expires_at DATETIME NULL,
            created_at          DATETIME NOT NULL,
            last_used_at        DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_client_id_hash (client_id_hash),
            UNIQUE INDEX idx_dedupe_key (dedupe_key),
            INDEX idx_registration_created (registration, created_at)";
    }
}
