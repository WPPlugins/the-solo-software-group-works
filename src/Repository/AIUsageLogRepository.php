<?php
// src/Repository/AIUsageLogRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AIUsageLogEntry;

/**
 * Repository for AI usage rows. Backs rate limiting and the daily
 * usage meter through windowed counts, and supplies the cleanup
 * cron with the age cutoff for pruning.
 *
 * Rows carry no provider mode, so a count spans managed, keys, and
 * connectors alike. That suits the per-user daily cap, which
 * applies in every mode. The license allowance is a different figure
 * and never comes from here: it is read from the managed proxy,
 * which is the only party that meters it.
 */
final class AIUsageLogRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_ai_usage_log';
    protected ?string $modelClass = AIUsageLogEntry::class;

    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // usage rows are not listed in the admin views
    }

    /**
     * Count a user's rows since a datetime (site tz string), on
     * every channel unless narrowed. The prompt windows count the
     * web and SMS turns and the AI app windows the mcp tool calls,
     * and neither sees the other's rows. A grant narrows the count
     * to one connection, a tool prefix to one kind of call
     * (confirm:, undo:).
     *
     * @param string[] $channels
     */
    public function countSince(
        int $userId,
        string $since,
        array $channels = [],
        ?int $grantId = null,
        ?string $toolPrefix = null
    ): int {
        $query = $this->query()
            ->filter('user_id', $userId)
            ->wherePrepared('created_at >= %s', $since);

        $this->narrow($query, $channels, $grantId, $toolPrefix);

        return $this->executeCount($query);
    }

    /**
     * Rows one connection wrote since a datetime, optionally one
     * kind of call and one status: the confirm ceiling counts the
     * confirmations that ran, not the ones refused.
     */
    public function countForGrantSince(int $grantId, string $since, ?string $toolPrefix = null, ?string $status = null): int
    {
        $query = $this->query()
            ->filter('grant_id', $grantId)
            ->wherePrepared('created_at >= %s', $since);

        $this->narrow($query, [], null, $toolPrefix);

        if ($status !== null) {
            $query->filter('status', $status);
        }

        return $this->executeCount($query);
    }

    /**
     * Rows each of several connections wrote since a datetime, and
     * how many of those were confirmations that ran, in one query:
     * grant id => [calls, confirmed]. A connection with no rows is
     * absent. GROUP BY requires raw SQL.
     *
     * @param int[] $grantIds
     * @return array<int, array{calls: int, confirmed: int}>
     */
    public function countsForGrantsSince(array $grantIds, string $since): array
    {
        $grantIds = array_values(array_unique(array_map('intval', $grantIds)));

        if ($grantIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($grantIds), '%d'));
        $params       = array_merge(
            [AIUsageLogEntry::STATUS_OK, $this->db->esc_like('confirm:') . '%', $this->table],
            $grantIds,
            [$since]
        );

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT grant_id,
                        COUNT(*) AS calls,
                        SUM(CASE WHEN status = %s AND tool_name LIKE %s THEN 1 ELSE 0 END) AS confirmed
                 FROM %i
                 WHERE grant_id IN ($placeholders)
                   AND created_at >= %s
                 GROUP BY grant_id",
                ...$params
            ),
            ARRAY_A
        );

        $counts = [];

        foreach ($rows ?: [] as $row) {
            $counts[(int) $row['grant_id']] = [
                'calls'     => (int) $row['calls'],
                'confirmed' => (int) $row['confirmed'],
            ];
        }

        return $counts;
    }

    /** When a connection last carried out a confirmed Committed action, as the row's created_at, or null. */
    public function lastConfirmAt(int $grantId): ?string
    {
        $query = $this->query()
            ->filter('grant_id', $grantId)
            ->filter('status', AIUsageLogEntry::STATUS_OK);

        $this->narrow($query, [], null, 'confirm:');

        $value = $this->aggregate($query, 'MAX', 'created_at');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Rows one feature has written since a datetime, whoever they are
     * logged to: what a structured call made with nobody at the
     * keyboard is held to in a day (StructuredCall::unattendedDenial()).
     */
    public function featureCountSince(string $feature, string $since): int
    {
        $query = $this->query()
            ->filter('tool_name', $feature)
            ->wherePrepared('created_at >= %s', $since);

        return $this->executeCount($query);
    }

    /**
     * Turns one user has run since a datetime: the web and SMS
     * channels, where a row is a turn.
     */
    public function promptsSince(int $userId, string $since): int
    {
        return $this->countSince(
            $userId,
            $since,
            [AIUsageLogEntry::CHANNEL_WEB, AIUsageLogEntry::CHANNEL_SMS]
        );
    }

    /** @param string[] $channels */
    private function narrow(QueryBuilder $query, array $channels, ?int $grantId, ?string $toolPrefix): void
    {
        if ($channels) {
            $query->wherePrepared(
                'channel IN (' . implode(', ', array_fill(0, count($channels), '%s')) . ')',
                ...array_values($channels)
            );
        }

        if ($grantId !== null) {
            $query->filter('grant_id', $grantId);
        }

        if ($toolPrefix !== null) {
            $query->wherePrepared('tool_name LIKE %s', $this->db->esc_like($toolPrefix) . '%');
        }
    }

    /** Remove usage rows created before the given datetime. */
    public function deleteOlderThan(string $before): int
    {
        $query = $this->query()
            ->wherePrepared('created_at < %s', $before);

        return $this->executeDelete($query);
    }
}
