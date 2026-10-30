<?php
// src/Database/Tables/AIOAuthCodeTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * OAuth authorization codes: the one-time code a consent hands
 * the AI app, which it exchanges for tokens within two minutes.
 * Only the code's hash is stored. The row keeps everything the
 * exchange must match (client, user, the exact redirect, the PKCE
 * challenge, scope and resource); used_at is the single-use
 * claim, and grant_id records which grant the exchange created so
 * a replay of a spent code can revoke it.
 */
final class AIOAuthCodeTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'ai_oauth_codes'; }

    protected function schema(): string
    {
        return "
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code_hash      CHAR(64) NOT NULL,
            client_row_id  BIGINT UNSIGNED NOT NULL,
            user_id        BIGINT UNSIGNED NOT NULL,
            redirect_uri   TEXT NOT NULL,
            code_challenge VARCHAR(128) NOT NULL,
            scope          VARCHAR(255) NOT NULL DEFAULT 'crm',
            resource       VARCHAR(255) NOT NULL,
            grant_id       BIGINT UNSIGNED NULL,
            expires_at     DATETIME NOT NULL,
            used_at        DATETIME NULL,
            created_at     DATETIME NOT NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_code_hash (code_hash),
            INDEX idx_expires (expires_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_ai_oauth_code_client',
            'client_row_id', AIOAuthClientTable::tableName(), 'id', 'CASCADE');
    }
}
