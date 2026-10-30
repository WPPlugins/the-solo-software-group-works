<?php
// src/Repository/CampaignRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Campaign;
use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for campaigns.
 *
 * Standard CRUD plus reverse promo code lookup, slug lookup
 * for stock seeding, and search.
 *
 * findPaginated/countFiltered override for the synthetic
 * 'scheduled' status filter (resolved from message queue).
 */
final class CampaignRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_campaigns';
    protected ?string $modelClass = Campaign::class;

    /**
     * Find a campaign by slug (for stock seeding).
     * Includes deleted so seeder can detect existing slugs.
     */
    public function findBySlug(string $slug): ?Campaign
    {
        return $this->findOneBy('slug', $slug, true);
    }

    // -- Reverse promo code lookup

    /**
     * Find the single campaign linked to a promo code.
     */
    public function findByPromoCodeId(int $promoCodeId): ?Campaign
    {
        if ($promoCodeId <= 0) {
            return null;
        }
        return $this->findOneBy('promo_code_id', $promoCodeId);
    }

    /**
     * Batch reverse lookup for a list of promo code IDs.
     * Returns a map keyed by promo_code_id for list rendering.
     *
     * @param int[] $promoCodeIds
     * @return array<int, Campaign>
     */
    public function findByPromoCodeIds(array $promoCodeIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $promoCodeIds),
            fn($id) => $id > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE promo_code_id IN ({$placeholders})
                   AND deleted_at IS NULL",
                $this->table,
                ...$ids
            ),
            ARRAY_A
        );

        $map = [];
        foreach ($rows ?: [] as $row) {
            $campaign = new Campaign($row);
            $map[(int) $row['promo_code_id']] = $campaign;
        }

        return $map;
    }

    // -- Pagination (synthetic 'scheduled' status)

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
        foreach ($filters->all() as $filter) {
            if ($filter->getName() === 'status') {
                continue;
            }
            $query->filter(
                $filter->getName(),
                $filter->getValue(),
                $filter->getOperator()
            );
        }
    }

    /**
     * Translate a status filter into WHERE clauses.
     * 'scheduled' resolves to pending queue rows.
     */
    private function applyStatusFilter(
        QueryBuilder $query,
        mixed $value
    ): void {
        $status = is_string($value) ? trim($value) : '';
        if ($status === '') {
            return;
        }

        if ($status === Campaign::DISPLAY_SCHEDULED) {
            $queueTable = $this->db->prefix . 'tssg_works_message_queue';

            $query->wherePrepared(
                "id IN (SELECT subject_id FROM %i"
                . " WHERE subject_model = %s AND status = 'pending')",
                $queueTable,
                Campaign::class
            );
            $query->wherePrepared('status <> %s', Campaign::STATUS_SENDING);
            return;
        }

        $query->filter('status', $status);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['title', 'reference_number', 'slug'],
            dateFields: ['created_at', 'updated_at'],
        );
    }
}
