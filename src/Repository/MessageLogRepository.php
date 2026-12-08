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

    /**
     * What was sent to a person, oldest first: by the address, and by
     * each record the address found as the recipient, which is how a
     * text to their number is known (Privacy\Sources\MessageRecords).
     *
     * @param list<array{0: string, 1: int}> $records recipient class and id
     * @return MessageLog[]
     */
    public function forPerson(string $email, array $records): array
    {
        $where = $this->personWhere($email, $records);

        return $where === null ? [] : $this->execute($where->sortBy('created_at', 'ASC'));
    }

    /** Delete what forPerson() finds; the number of rows deleted. */
    public function deleteForPerson(string $email, array $records): int
    {
        $where = $this->personWhere($email, $records);

        return $where === null ? 0 : $this->executeDelete($where);
    }

    /**
     * How many rows name a mailbox, since a time where one is given.
     * A row is one recipient, so the count since an hour ago is what
     * the mailbox sent in the hour (MAIL.md, Pacing), and the count
     * with no time says whether the log names the mailbox at all.
     */
    public function countForMailbox(int $mailboxId, ?string $since = null): int
    {
        $query = $this->query()->filter('mailbox_id', $mailboxId);

        if ($since !== null) {
            $query->filter('created_at', $since, '>=');
        }

        return $this->executeCount($query);
    }

    private function personWhere(string $email, array $records): ?QueryBuilder
    {
        $parts = [];
        $args  = [];

        if ($email !== '') {
            $parts[] = 'recipient_email = %s';
            $args[]  = $email;
        }
        foreach ($records as [$class, $id]) {
            $parts[] = '(recipient_model = %s AND recipient_id = %d)';
            $args[]  = (string) $class;
            $args[]  = (int) $id;
        }
        if ($parts === []) {
            return null;
        }

        return $this->query()->wherePrepared('(' . implode(' OR ', $parts) . ')', ...$args);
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
