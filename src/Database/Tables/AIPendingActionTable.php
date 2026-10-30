<?php
// src/Database/Tables/AIPendingActionTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Pending Committed actions awaiting confirmation. One row per
 * user per channel: writing a new proposal replaces any existing
 * one for that user and channel. The confirm token is unique and
 * the row is deleted on confirm, cancel, or expiry.
 *
 * grant_id is the AI app connection that staged an mcp row, so a
 * confirmation from another connection of the same person is
 * refused; it is 0 on the web and SMS channels.
 */
final class AIPendingActionTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected const ENUM_EXPECT = ['channel' => ['web', 'sms', 'mcp']];

    protected static function tableSuffix(): string { return 'ai_pending_actions'; }

    protected function schema(): string
    {
        return "
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id       BIGINT UNSIGNED NOT NULL,
            channel       ENUM('web','sms','mcp') NOT NULL DEFAULT 'web',
            grant_id      BIGINT UNSIGNED NOT NULL DEFAULT 0,
            tool_name     VARCHAR(64) NOT NULL,
            params        LONGTEXT NOT NULL,
            summary       TEXT NOT NULL,
            confirm_token VARCHAR(64) NOT NULL,
            expires_at    DATETIME NOT NULL,
            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_user_channel (user_id, channel),
            UNIQUE INDEX idx_confirm_token (confirm_token),
            INDEX idx_expires (expires_at)";
    }
}
