<?php
// src/Database/Tables/AIUsageLogTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Per-prompt usage log. Feeds rate limiting (rows within a
 * window), the Logs hub AI tab, and admin visibility. Token
 * counts come from provider result metadata and may be null when
 * a provider omits them. cached_tokens is the share of
 * input_tokens the provider served from its prompt cache: null
 * on a row written before the column existed, zero on a call
 * that read nothing from cache.
 *
 * Every turn writes one row. tool_calls counts tool executions;
 * provider_calls counts round trips to the provider, retries
 * included, so token totals read as calls times payload instead
 * of one opaque number. A provider failure writes status 'error'
 * with the provider's code, message, and raw error payload, so a
 * customer running their own keys can see exactly what their
 * provider returned. Rows past ninety days are removed by the
 * cleanup cron.
 *
 * A call from a connected AI app (channel mcp) writes one row per
 * tool call instead of per turn: no provider is called, so the
 * token columns stay null, tool_name says which tool ran (or
 * confirm:, cancel: or undo: what), and grant_id names the
 * connection, so the Connected Apps lists can count calls per app.
 */
final class AIUsageLogTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected const ENUM_EXPECT = ['channel' => ['web', 'sms', 'mcp']];

    protected static function tableSuffix(): string { return 'ai_usage_log'; }

    protected function schema(): string
    {
        return "
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id        BIGINT UNSIGNED NOT NULL,
            channel        ENUM('web','sms','mcp') NOT NULL DEFAULT 'web',
            prompt_chars   INT UNSIGNED NOT NULL DEFAULT 0,
            tool_calls     TINYINT UNSIGNED NOT NULL DEFAULT 0,
            provider_calls TINYINT UNSIGNED NOT NULL DEFAULT 0,
            input_tokens   INT UNSIGNED NULL,
            cached_tokens  INT UNSIGNED NULL,
            output_tokens  INT UNSIGNED NULL,
            status         ENUM('ok','error') NOT NULL DEFAULT 'ok',
            error_code     VARCHAR(64) NULL,
            error_message  TEXT NULL,
            error_data     TEXT NULL,
            model          VARCHAR(96) NULL,
            duration_ms    INT UNSIGNED NULL,
            tool_name      VARCHAR(64) NULL,
            grant_id       BIGINT UNSIGNED NULL,
            created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_user_created (user_id, created_at),
            INDEX idx_user_channel_created (user_id, channel, created_at),
            INDEX idx_grant_created (grant_id, created_at)";
    }
}
