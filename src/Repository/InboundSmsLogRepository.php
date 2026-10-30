<?php
// src/Repository/InboundSmsLogRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\InboundSmsLog;

/**
 * Inbound SMS log repository.
 *
 * Read-only from the UI; the webhook is the only writer.
 * No deleted_at or draft columns -- scopeForViewMode is
 * a no-op so the base pagination methods work correctly.
 */
final class InboundSmsLogRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_inbound_sms_log';
    protected ?string $modelClass = InboundSmsLog::class;

    /**
     * No draft or deleted_at columns -- no-op.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // Intentionally empty
    }

    /**
     * Fast existence check by Twilio MessageSid.
     * Used by the webhook to deduplicate retries.
     */
    public function existsByMessageSid(string $sid): bool
    {
        if ($sid === '') {
            return false;
        }

        return $this->executeCount(
            $this->query()->filter('twilio_message_sid', $sid)
        ) > 0;
    }

    /**
     * Total count of all inbound entries.
     */
    public function totalCount(): int
    {
        return $this->executeCount($this->query());
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['from_phone', 'body', 'keyword', 'received_at'],
            dateFields: ['created_at', 'updated_at', 'received_at'],
            includeDeleted: true,
        );
    }
}
