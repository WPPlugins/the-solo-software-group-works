<?php
// src/Repository/PromoCodeRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\PromoCode;
use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for promo codes.
 *
 * Case-insensitive code lookup, active code filtering,
 * atomic usage increment, and runtime status filtering
 * (expired/exhausted derived from expires_at + usage).
 *
 * No draft column -- scopeForViewMode handles two modes
 * (default + trash).
 */
final class PromoCodeRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_promo_codes';
    protected ?string $modelClass = PromoCode::class;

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
     * Find a promo code by its code string (case-insensitive).
     */
    public function findByCode(string $code): ?PromoCode
    {
        [$sql, $params] = $this->query()
            ->excludeDeleted()
            ->where(
                $this->db->prepare("LOWER(code) = LOWER(%s)", $code)
            )
            ->limit(1)
            ->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? new PromoCode($row) : null;
    }

    /**
     * Is this code taken, including by a soft-deleted row?
     *
     * idx_code is UNIQUE and carries no deleted_at, so a
     * soft-deleted code still owns its string. findByCode() hides
     * those, which would let a seeder decide a code is free and
     * then lose the insert to a duplicate key.
     */
    public function codeExists(string $code): bool
    {
        return $this->executeCount(
            $this->query()->where(
                $this->db->prepare('LOWER(code) = LOWER(%s)', $code)
            )
        ) > 0;
    }

    /**
     * All usable promo codes (active, not expired, not
     * exhausted).
     *
     * @return PromoCode[]
     */
    public function findActive(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('status', 'active')
                ->wherePrepared(
                    "(expires_at IS NULL OR expires_at > %s)",
                    current_time('mysql')
                )
                ->where("(max_uses IS NULL OR current_uses < max_uses)")
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * Atomically take one use, and only while the code has one left:
     * false when it is used up, or the write failed. The limit is asked
     * in the statement itself, so two requests that each read one use
     * left cannot both take it (security pass 5, R6 M10). Raw SQL
     * required for the atomic increment expression.
     */
    public function incrementUsage(int $id): bool
    {
        $result = $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET current_uses = current_uses + 1,
                     updated_at = %s
                 WHERE id = %d
                   AND (max_uses IS NULL OR current_uses < max_uses)",
                $this->table,
                current_time('mysql'),
                $id
            )
        );

        return is_int($result) && $result > 0;
    }

    /**
     * Atomically decrement usage count (clamped at 0).
     * Raw SQL required for atomic decrement with floor. The
     * column is unsigned, so the floor is applied before the
     * subtraction: current_uses - 1 at 0 is an out-of-range
     * error, not -1.
     */
    public function decrementUsage(int $id): bool
    {
        $result = $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET current_uses = GREATEST(current_uses, 1) - 1,
                     updated_at = %s
                 WHERE id = %d",
                $this->table,
                current_time('mysql'),
                $id
            )
        );

        return $result !== false;
    }

    // -- Pagination (no draft + runtime status)

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $filters = $filters->expand($this->modelClass);
        $sort    = $this->declaredSort($sort);
        $query   = $this->query();

        $this->scopeForViewMode($query, $viewMode);
        $this->applyNonStatusFilters($query, $filters);
        $this->applyStatusFilter($query, $filters->getValue('status'));

        $query->sort($sort)->paginate($perPage, $page);

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), $sort
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->execute($query);
    }

    public function countFiltered(
        FilterCollection $filters,
        string $viewMode = 'default'
    ): int {
        $filters = $filters->expand($this->modelClass);
        $query   = $this->query();

        $this->scopeForViewMode($query, $viewMode);
        $this->applyNonStatusFilters($query, $filters);
        $this->applyStatusFilter($query, $filters->getValue('status'));

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), null
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->executeCount($query);
    }

    /**
     * Apply every filter except status (handled separately).
     */
    private function applyNonStatusFilters(
        QueryBuilder $query,
        FilterCollection $filters
    ): void {
        $showGenerated = $filters->getValue('show_generated', 'hide');

        foreach ($filters->all() as $filter) {
            $name = $filter->getName();
            if ($name === 'status' || $name === 'show_generated') {
                continue;
            }
            $query->filter(
                $name,
                $filter->getValue(),
                $filter->getOperator()
            );
        }

        if ($showGenerated !== 'show') {
            $query->where('generated_by IS NULL');
        }
    }

    /**
     * Translate runtime status into WHERE clauses.
     */
    private function applyStatusFilter(
        QueryBuilder $query,
        mixed $value
    ): void {
        $statusValue = is_string($value) ? trim($value) : '';
        if ($statusValue === '') {
            return;
        }

        $now = current_time('mysql');

        switch ($statusValue) {
            case PromoCode::STATUS_ACTIVE:
                $query->filter('status', 'active');
                $query->wherePrepared(
                    "(expires_at IS NULL OR expires_at > %s)",
                    $now
                );
                $query->where('(max_uses IS NULL OR current_uses < max_uses)');
                break;

            case PromoCode::STATUS_DISABLED:
                $query->filter('status', 'disabled');
                break;

            case PromoCode::STATUS_EXPIRED:
                $query->wherePrepared(
                    'expires_at IS NOT NULL AND expires_at <= %s',
                    $now
                );
                break;

            case PromoCode::STATUS_EXHAUSTED:
                $query->where(
                    'max_uses IS NOT NULL AND current_uses >= max_uses'
                );
                break;
        }
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['code', 'description'],
            dateFields: ['created_at', 'updated_at', 'expires_at'],
        );
    }
}
