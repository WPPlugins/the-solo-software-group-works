<?php
// src/Database/Tables/AIOAuthTokenTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * OAuth tokens, hashed. kind is what the token is good for: an
 * access token (one hour), a refresh token (rotates on use; the
 * new one records its parent so a replay of the old one, or of a
 * sibling the grace window issued, can be told from a fresh
 * presentation), or a sign-in key (a long-lived access token a
 * person created themselves for an app whose sign-in fails).
 *
 * rotated_at marks a refresh token that was exchanged, and
 * superseded_at one whose sibling won the race; both stay for a
 * week so the reuse detection has something to recognise. Rows go
 * with their grant.
 */
final class AIOAuthTokenTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'ai_oauth_tokens'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            grant_id      BIGINT UNSIGNED NOT NULL,
            kind          ENUM('access','refresh','key') NOT NULL,
            token_hash    CHAR(64) NOT NULL,
            parent_id     BIGINT UNSIGNED NULL,
            expires_at    DATETIME NOT NULL,
            rotated_at    DATETIME NULL,
            superseded_at DATETIME NULL,
            created_at    DATETIME NOT NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_token_hash (token_hash),
            INDEX idx_grant_kind (grant_id, kind),
            INDEX idx_parent (parent_id),
            INDEX idx_expires (expires_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_ai_oauth_token_grant',
            'grant_id', AIOAuthGrantTable::tableName(), 'id', 'CASCADE');
    }
}
