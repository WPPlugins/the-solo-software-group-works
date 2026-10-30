<?php
// src/Repository/AIConversationRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AIConversation;

/**
 * Repository for AI conversations. One row per user per channel.
 * Conversations carry neither draft nor deleted_at, so the
 * view-mode scope is a no-op.
 */
final class AIConversationRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_ai_conversations';
    protected ?string $modelClass = AIConversation::class;

    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // no draft or trash for conversations
    }

    /**
     * Remove conversations idle since before a datetime.
     *
     * The pipeline blanks a stale window when its owner comes
     * back, which never happens for somebody who used the
     * assistant once and moved on. Their prompts, replies, and
     * tool traces name clients and carry record references, so
     * the row is data worth expiring rather than keeping.
     */
    public function deleteIdleSince(string $before): int
    {
        $query = $this->query()->wherePrepared('last_active < %s', $before);

        return $this->executeDelete($query);
    }

    /** The user's conversation for a channel, or null. */
    public function forUserChannel(int $userId, string $channel): ?AIConversation
    {
        $query = $this->query()
            ->filter('user_id', $userId)
            ->filter('channel', $channel)
            ->limit(1);

        $rows = $this->execute($query);

        return $rows[0] ?? null;
    }
}
