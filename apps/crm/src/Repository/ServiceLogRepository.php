<?php
// src/Repository/ServiceLogRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Database\Tables\JobTable;
use TSSG\Works\Crm\Database\Tables\ServiceVisitTable;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\PreparedFilter;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for service log entries.
 *
 * Queries by job, by visit (one or a batch), and search. Has
 * deleted_at but no draft column -- scopeForViewMode handles
 * two modes (default + trash).
 *
 * Reads are unscoped, as on the visit repository: a list narrows
 * itself to the viewer through scopeToAssignee(), and the service
 * panel's reads take the viewer as an argument.
 */
final class ServiceLogRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_service_logs';
    protected ?string $modelClass = ServiceLog::class;

    /**
     * Key of the viewer scope in a FilterCollection, so a second
     * scopeToAssignee() replaces the first rather than stacking.
     */
    public const SCOPE_FILTER = 'assignee_scope';

    /**
     * No draft column -- skip draft modes entirely.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        match ($viewMode) {
            'trash' => $query->where('deleted_at IS NOT NULL'),
            default => $query->excludeDeleted(),
        };
    }

    /**
     * All non-deleted logs for a job, newest first.
     *
     * @return ServiceLog[]
     */
    public function findByJob(int $jobId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('job_id', $jobId)
                ->sortBy('service_date', 'DESC')
        );
    }

    /**
     * Most recent logs for inline display on the service
     * edit page.
     *
     * @return ServiceLog[]
     */
    public function findByJobRecent(int $jobId, int $limit = 10): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('job_id', $jobId)
                ->sortBy('service_date', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * The single log recording a given visit, or null when none
     * has been created yet.
     */
    public function findByVisitId(int $visitId): ?ServiceLog
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('visit_id', $visitId)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * The live log of each of a set of visits in one query, keyed by
     * visit id, for a list that would otherwise ask findByVisitId()
     * per row. A visit with no live log has no key. Should a visit
     * ever hold two, the older one (lowest id) wins.
     *
     * @param int[] $visitIds
     * @return array<int, ServiceLog>
     */
    public function findByVisitIds(array $visitIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $visitIds),
            fn($id) => $id > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        $logs = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->where($this->db->prepare("visit_id IN ({$placeholders})", ...$ids))
                ->sortBy('id', 'ASC')
        );

        $byVisit = [];
        foreach ($logs as $log) {
            $visitId = (int) $log->visit_id;

            if (!isset($byVisit[$visitId])) {
                $byVisit[$visitId] = $log;
            }
        }

        return $byVisit;
    }

    /**
     * Incomplete logs on one job, newest first, capped.
     * $scopeUserId narrows them to that viewer's (Part 5); null
     * reads every log.
     *
     * @return ServiceLog[]
     */
    public function findIncompleteByJob(int $jobId, int $limit = 10, ?int $scopeUserId = null): array
    {
        $query = $this->query()
            ->excludeDeleted()
            ->filter('job_id', $jobId)
            ->filter('is_completed', 0)
            ->sortBy('service_date', 'DESC')
            ->limit($limit);

        return $this->execute($this->applyAssigneeScope($query, $scopeUserId));
    }

    /**
     * Live logs on one job. $scopeUserId as findIncompleteByJob().
     */
    public function countByJob(int $jobId, ?int $scopeUserId = null): int
    {
        return $this->executeCount(
            $this->applyAssigneeScope(
                $this->query()
                    ->excludeDeleted()
                    ->filter('job_id', $jobId),
                $scopeUserId
            )
        );
    }

    // -- Viewer scope (Part 5)

    /**
     * The logs a user may see, as a WHERE predicate and its params
     * in textual order. $alias qualifies the columns ('' leaves
     * them bare), for the AI's aliased tables.
     *
     * A CRM User sees the logs of every service they lead and of
     * the visits assigned to them. A field-only account (a
     * Servicer) sees the logs of the visits whose effective
     * assignee they are, the visit rule in
     * ServiceVisitRepository::assigneePredicate(). A log whose visit
     * was hard-deleted (visit_id set to NULL by the foreign key)
     * has no assignee, so only its service's lead reaches it here.
     * The lead branch is for isCrmUser() alone: leads stay core.
     *
     * Managers see everything, but that is the caller's check
     * (Access::canViewAllSchedules()): this always narrows. No
     * user, no rows.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function assigneePredicate(int $userId, string $alias = ''): array
    {
        if ($userId <= 0) {
            return ['1 = 0', []];
        }

        $a = $alias === '' ? '' : $alias . '.';

        if (Access::isCrmUser($userId)) {
            return [
                "({$a}job_id IN (SELECT scope_j.id FROM %i AS scope_j WHERE scope_j.assigned_to = %d)"
                    . " OR {$a}visit_id IN (SELECT scope_v.id FROM %i AS scope_v WHERE scope_v.assigned_user_id = %d))",
                [JobTable::tableName(), $userId, ServiceVisitTable::tableName(), $userId],
            ];
        }

        return [
            "{$a}visit_id IN (SELECT scope_v.id FROM %i AS scope_v"
                . ' WHERE scope_v.assigned_user_id = %d'
                . ' OR ((scope_v.assigned_user_id IS NULL OR scope_v.assigned_user_id = 0) AND scope_v.unassigned = 0'
                . ' AND scope_v.service_id IN (SELECT scope_j.id FROM %i AS scope_j WHERE scope_j.assigned_to = %d)))',
            [ServiceVisitTable::tableName(), $userId, JobTable::tableName(), $userId],
        ];
    }

    /**
     * Narrow a list's filters to the logs the user may see. A
     * manager's filters pass through untouched. The predicate is
     * prepared here and carried as one filter under SCOPE_FILTER,
     * so a second call replaces the first. Mutates and returns the
     * collection it was given; nothing is held on the shared
     * repository.
     */
    public function scopeToAssignee(FilterCollection $filters, int $userId): FilterCollection
    {
        if (Access::canViewAllSchedules($userId)) {
            return $filters;
        }

        [$sql, $params] = self::assigneePredicate($userId);

        $fragment = $params === [] ? $sql : $this->db->prepare($sql, ...$params);

        return $filters->add(new PreparedFilter(self::SCOPE_FILTER, $fragment));
    }

    /**
     * The same scope on a builder, for the panel reads. A null user
     * is the system's read and stays unscoped, as does a manager.
     */
    private function applyAssigneeScope(QueryBuilder $query, ?int $userId): QueryBuilder
    {
        if ($userId === null || Access::canViewAllSchedules($userId)) {
            return $query;
        }

        [$sql, $params] = self::assigneePredicate($userId);

        return $params === []
            ? $query->where($sql)
            : $query->wherePrepared($sql, ...$params);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['notes'],
            dateFields: ['service_date', 'created_at', 'updated_at'],
            defaultSortField: 'service_date',
        );
    }
}
