<?php
// src/Database/Tables/AIOAuthGrantTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * OAuth grants: one person's standing permission for one AI app
 * to act as them, the row the Connected Apps lists show and the
 * one a Disconnect revokes. Tokens hang off it and go with it.
 *
 * vendor and label are copied from the client at consent time so
 * the list reads the same after the client row is swept. resource
 * is the connection address the tokens are bound to. refresh is
 * whether the app was issued refresh tokens. A revoked grant keeps
 * its row, and its token hashes, for thirty days so a token
 * presented late is still recognised and refused as revoked
 * rather than treated as unknown; revoked_reason says why.
 */
final class AIOAuthGrantTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'ai_oauth_grants'; }

    protected function schema(): string
    {
        return "
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id        BIGINT UNSIGNED NOT NULL,
            client_row_id  BIGINT UNSIGNED NOT NULL,
            vendor         VARCHAR(16) NOT NULL DEFAULT '',
            label          VARCHAR(100) NOT NULL DEFAULT '',
            redirect_host  VARCHAR(255) NOT NULL DEFAULT '',
            scope          VARCHAR(255) NOT NULL DEFAULT 'crm',
            resource       VARCHAR(255) NOT NULL,
            refresh        TINYINT(1) NOT NULL DEFAULT 1,
            created_at     DATETIME NOT NULL,
            last_used_at   DATETIME NULL,
            expires_at     DATETIME NOT NULL,
            revoked_at     DATETIME NULL,
            revoked_reason VARCHAR(32) NULL,

            PRIMARY KEY (id),
            INDEX idx_user_revoked (user_id, revoked_at),
            INDEX idx_client_user (client_row_id, user_id),
            INDEX idx_revoked (revoked_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_ai_oauth_grant_client',
            'client_row_id', AIOAuthClientTable::tableName(), 'id', 'CASCADE');
    }
}
