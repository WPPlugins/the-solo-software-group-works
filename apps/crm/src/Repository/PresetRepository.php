<?php
// src/Repository/PresetRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Utils\NameMatch;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for presets.
 *
 * Lookup queries, default uniqueness enforcement, usage
 * tracking, apply-dropdown ordering, and the assistant's
 * token-scored search.
 */
final class PresetRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_presets';
    protected ?string $modelClass = Preset::class;

    /**
     * Bump usage tracking after a successful apply.
     * Raw SQL required for atomic increment.
     */
    public function recordUsage(int $presetId): bool
    {
        $now = current_time('mysql');

        $result = $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET use_count = use_count + 1,
                     last_used_at = %s,
                     updated_at = %s
                 WHERE id = %d",
                $this->table,
                $now, $now, $presetId
            )
        );

        return $result !== false;
    }

    /**
     * Ordered list for apply dropdowns: pinned first, then most
     * used, then most recent. Multi-column sort requires raw SQL
     * (QB supports single SortCriteria).
     *
     * @return Preset[]
     */
    public function findForApply(int $limit = 20): array
    {
        $sql = "SELECT * FROM %i
                WHERE deleted_at IS NULL
                  AND draft = 0
                ORDER BY
                  is_priority DESC,
                  use_count DESC,
                  last_used_at IS NULL,
                  last_used_at DESC,
                  name ASC
                LIMIT %d";

        $rows = $this->db->get_results(
            $this->db->prepare($sql, $this->table, $limit),
            ARRAY_A
        );

        return array_map(fn($row) => new Preset($row), $rows ?: []);
    }

    /**
     * Token-scored lookup for the assistant. The term splits into
     * word roots (light suffix stripping, so "cleaning" reaches
     * "Deep Clean"); each root matches name and admin_note, and
     * rows order by roots hit, then usage. Excludes drafts and
     * deleted rows. Scored OR matching requires raw SQL (QB has
     * no OR groups or order expressions).
     *
     * @return Preset[]
     */
    public function searchForAi(string $term, int $limit = 5): array
    {
        $tokens = $this->searchTokens($term);

        if ($tokens === []) {
            return [];
        }

        $clauses = [];
        $where   = [];
        $order   = [];

        foreach ($tokens as $token) {
            $like      = '%' . $this->db->esc_like($token) . '%';
            $clauses[] = "(name LIKE %s OR COALESCE(admin_note, '') LIKE %s)";
            $where[]   = $like;
            $where[]   = $like;
            $order[]   = $like;
            $order[]   = $like;
        }

        $matchExpr = '(' . implode(' + ', $clauses) . ')';

        $sql = "SELECT * FROM %i
                WHERE deleted_at IS NULL
                  AND draft = 0
                  AND (" . implode(' OR ', $clauses) . ")
                ORDER BY {$matchExpr} DESC,
                  use_count DESC,
                  name ASC
                LIMIT %d";

        $rows = $this->db->get_results(
            $this->db->prepare($sql, ...array_merge([$this->table], $where, $order, [$limit])),
            ARRAY_A
        );

        return array_map(fn($row) => new Preset($row), $rows ?: []);
    }

    /**
     * Word roots worth matching, as LIKE terms.
     *
     * NameMatch owns the definition of a root so the preset LIKE
     * terms and the assistant's label scoring cannot drift apart:
     * a phrase that reaches a preset should reach a service of the
     * same name.
     *
     * @return string[] at most six unique roots
     */
    private function searchTokens(string $term): array
    {
        return NameMatch::roots($term);
    }

    /**
     * Total usable presets (drives apply-bar visibility).
     */
    public function countUsable(): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
        );
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['name', 'admin_note'],
            dateFields: ['created_at', 'updated_at', 'last_used_at'],
            defaultSortField: 'name',
            defaultSortDirection: 'ASC',
        );
    }
}
