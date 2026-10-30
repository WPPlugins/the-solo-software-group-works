<?php
// src/Model/AIConversation.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\AIConversationRepository;

/**
 * A user's rolling AI conversation for one channel. The turns
 * column holds the JSON message window; helpers here decode and
 * encode it so callers work with arrays.
 */
class AIConversation extends AbstractModel
{
    public const CHANNEL_WEB = 'web';
    public const CHANNEL_SMS = 'sms';
    public const CHANNEL_MCP = 'mcp';

    /** Every channel a tool can run on; the ENUM the AI tables share. */
    public const CHANNELS = [self::CHANNEL_WEB, self::CHANNEL_SMS, self::CHANNEL_MCP];

    protected function fieldTypes(): array
    {
        return [
            'user_id' => 'positive_int',
            'channel' => 'plaintext',
        ];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return (int) ($this->user_id ?? 0) > 0;
    }

    /** Decoded message array from the turns column. */
    public function messages(): array
    {
        $raw = $this->turns;

        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** Encode a message array into the turns column. */
    public function setMessages(array $messages): void
    {
        $this->turns = wp_json_encode(array_values($messages));
    }

    protected static function repositoryClass(): string
    {
        return AIConversationRepository::class;
    }
}
