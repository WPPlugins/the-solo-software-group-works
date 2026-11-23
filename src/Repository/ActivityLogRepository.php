<?php
// src/Repository/ActivityLogRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Utils\FilterCollection;

/**
 * Repository for the polymorphic activity_log table.
 *
 * Optional scoping by the exact loggable classes passed to the
 * constructor, which ActivityLog::repo() reads from the app's
 * activityScopes() for a scoped log. Unscoped (no classes): every
 * row, the hub's omni view. The match is exact, so a class whose
 * name contains another's (ServicePlan beside Service) files under
 * its own log only.
 *
 * No draft or deleted_at columns: scopeForViewMode is a no-op.
 */
class ActivityLogRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_activity_log';
    protected ?string $modelClass = ActivityLog::class;

    /** @var list<class-string> The loggable classes in scope; [] for all. */
    private array $types;

    /**
     * @param list<class-string> $types      the loggable classes this instance is scoped to; none for the omni view
     * @param ?class-string      $modelClass the log class the rows hydrate as: a scoped log reads as itself, so its own labels apply (LedgerActivityLog::actionLabel())
     */
    public function __construct(array $types = [], ?string $modelClass = null)
    {
        if ($modelClass !== null) {
            $this->modelClass = $modelClass;
        }
        parent::__construct();
        $this->types = array_values($types);
    }

    /**
     * Every read goes through here, so the scope rides every path.
     */
    public function query(): QueryBuilder
    {
        $qb = parent::query();
        if ($this->types !== []) {
            $this->scopeToTypes($qb);
        }
        return $qb;
    }

    /**
     * No draft or deleted_at columns -- no-op.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // Intentionally empty
    }

    /**
     * Total entries in scope (for list page pills).
     */
    public function countAll(): int
    {
        return $this->executeCount($this->query());
    }

    // -- Per-model queries

    public function findForModel(string $modelClass, int $modelId): array
    {
        return $this->execute(
            $this->query()
                ->filter('loggable_type', $modelClass)
                ->filter('loggable_id', $modelId)
                ->sortBy('created_at', 'DESC')
        );
    }

    public function findForModelPaginated(
        string $modelClass, int $modelId,
        int $limit = 20, int $offset = 0
    ): array {
        return $this->execute(
            $this->query()
                ->filter('loggable_type', $modelClass)
                ->filter('loggable_id', $modelId)
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
                ->offset($offset)
        );
    }

    public function countForModel(string $modelClass, int $modelId): int
    {
        return $this->executeCount(
            $this->query()
                ->filter('loggable_type', $modelClass)
                ->filter('loggable_id', $modelId)
        );
    }

    // -- Cleanup

    /** Delete all activity for a model (on force-delete). */
    public function deleteForModel(string $modelClass, int $modelId): int
    {
        return $this->executeDelete(
            $this->query()
                ->filter('loggable_type', $modelClass)
                ->filter('loggable_id', $modelId)
        );
    }

    /**
     * The entries a client made themselves, from a public page, oldest
     * first: each carries the address it came from
     * (Privacy\Sources\MessageRecords).
     *
     * @param list<int> $clientIds
     * @return ActivityLog[]
     */
    public function byClientActors(array $clientIds): array
    {
        $where = $this->clientActorsWhere($clientIds);

        return $where === null ? [] : $this->execute($where->sortBy('created_at', 'ASC'));
    }

    /** Delete what byClientActors() finds; the number of rows deleted. */
    public function deleteByClientActors(array $clientIds): int
    {
        $where = $this->clientActorsWhere($clientIds);

        return $where === null ? 0 : $this->executeDelete($where);
    }

    private function clientActorsWhere(array $clientIds): ?QueryBuilder
    {
        $clientIds = array_values(array_filter(array_map('intval', $clientIds)));
        if ($clientIds === []) {
            return null;
        }

        return $this->query()
            ->filter('actor_type', 'client')
            ->wherePrepared(
                'actor_id IN (' . implode(',', array_fill(0, count($clientIds), '%d')) . ')',
                ...$clientIds
            );
    }

    /** Delete entries older than a cutoff date. */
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
            columns: ['description', 'action'],
            includeDeleted: true,
        );
    }

    // -- Internal

    /**
     * Scope to rows whose loggable_type is one of the classes. The
     * names are bound, never spliced: the finished statement goes
     * through prepare(). (Distinct from the STI applyTypeScope() the
     * base class declares.)
     */
    private function scopeToTypes(QueryBuilder $qb): void
    {
        $clause = 'loggable_type IN (' . implode(', ', array_fill(0, count($this->types), '%s')) . ')';

        $qb->wherePrepared($clause, ...$this->types);
    }
}
