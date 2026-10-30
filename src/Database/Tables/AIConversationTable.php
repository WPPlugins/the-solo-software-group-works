<?php
// src/Database/Tables/AIConversationTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * AI conversation store. One row per user per channel holds the
 * rolling message window as JSON. Reset and pruning are handled
 * by the pipeline, not the schema. The mcp channel is declared
 * for parity with the other AI tables; an AI app keeps its own
 * conversation, so no mcp row is ever written here.
 */
final class AIConversationTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected const ENUM_EXPECT = ['channel' => ['web', 'sms', 'mcp']];

    protected static function tableSuffix(): string { return 'ai_conversations'; }

    protected function schema(): string
    {
        return "
            id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id      BIGINT UNSIGNED NOT NULL,
            channel      ENUM('web','sms','mcp') NOT NULL DEFAULT 'web',
            turns        LONGTEXT NULL,
            last_active  DATETIME NULL,
            created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_user_channel (user_id, channel),
            INDEX idx_last_active (last_active)";
    }
}
