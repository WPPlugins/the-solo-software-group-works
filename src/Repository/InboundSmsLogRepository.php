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
    /**
     * Rows received before the cutoff, for the daily retention task
     * (CleanupMessageLogs), as the outbound message log is trimmed.
     * Until pass 5 of the security review nothing deleted from this
     * table, though the model said the retention task did (R9 T2).
     */
    public function deleteOlderThan(string $cutoffDate): int
    {
        return $this->executeDelete(
            $this->query()
                ->filter('received_at', $cutoffDate, '<')
        );
    }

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

    /**
     * The texts received from a person's numbers, oldest first
     * (Privacy\Sources\MessageRecords).
     *
     * @param list<string> $phones digits only
     * @return InboundSmsLog[]
     */
    public function fromPhones(array $phones): array
    {
        $where = $this->phonesWhere($phones);

        return $where === null ? [] : $this->execute($where->sortBy('received_at', 'ASC'));
    }

    /** Delete what fromPhones() finds; the number of rows deleted. */
    public function deleteFromPhones(array $phones): int
    {
        $where = $this->phonesWhere($phones);

        return $where === null ? 0 : $this->executeDelete($where);
    }

    /**
     * The texts a record sent: from one of its numbers, or matched to
     * it as one of the clients a number belongs to, the newest first,
     * to a bound (Mail\Correspondence). A webhook hit whose signature
     * failed is no text anyone sent. The matched ids are kept as a
     * list with commas and no spaces (TwilioInboundHandler), so an id
     * is matched whole wherever it stands in the list.
     *
     * @param list<string> $phones digits only
     * @return InboundSmsLog[]
     */
    public function forTimeline(array $phones, int $clientId, int $limit): array
    {
        $parts = [];
        $args  = [];

        if ($phones !== []) {
            $parts[] = 'from_phone_clean IN (' . implode(',', array_fill(0, count($phones), '%s')) . ')';
            array_push($args, ...array_values($phones));
        }

        if ($clientId > 0) {
            $parts[] = '(matched_client_ids = %s OR matched_client_ids LIKE %s OR matched_client_ids LIKE %s OR matched_client_ids LIKE %s)';
            array_push($args, (string) $clientId, $clientId . ',%', '%,' . $clientId, '%,' . $clientId . ',%');
        }

        if ($parts === []) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('(' . implode(' OR ', $parts) . ')', ...$args)
                ->filter('action_taken', InboundSmsLog::ACTION_SIGNATURE_FAILED, '!=')
                ->sortBy('received_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    private function phonesWhere(array $phones): ?QueryBuilder
    {
        if ($phones === []) {
            return null;
        }

        return $this->query()->wherePrepared(
            'from_phone_clean IN (' . implode(',', array_fill(0, count($phones), '%s')) . ')',
            ...array_values($phones)
        );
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
