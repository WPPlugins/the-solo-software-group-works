<?php
// src/Repository/MessageLogRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MessageLog;

/**
 * Message log repository.
 *
 * Logs are never drafted or trashed. No deleted_at or draft
 * columns -- scopeForViewMode is a no-op so the base
 * pagination methods work correctly.
 *
 * Cleanup is handled by the retention cron task.
 */
final class MessageLogRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_message_log';
    protected ?string $modelClass = MessageLog::class;

    /**
     * No draft or deleted_at columns -- no-op.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // Intentionally empty
    }

    /**
     * Total count of all log entries.
     */
    public function totalCount(): int
    {
        return $this->executeCount($this->query());
    }

    /**
     * @return MessageLog[]
     */
    public function recent(int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * @return MessageLog[]
     */
    public function failed(int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->filter('status', 'failed')
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * Delete log entries older than a cutoff date.
     */
    public function deleteOlderThan(string $cutoffDate): int
    {
        return $this->executeDelete(
            $this->query()
                ->filter('created_at', $cutoffDate, '<')
        );
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['subject_rendered', 'recipient_email', 'recipient_phone', 'status', 'created_at'],
            includeDeleted: true,
        );
    }
}
