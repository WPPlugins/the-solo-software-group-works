<?php
// src/Repository/BankRuleRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BankRule;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Bank rules (modules/banking.md 3 and 5). The engine reads the active,
 * finished rules for an account or every account by priority then id;
 * the Rules list reads every finished rule with the account, action,
 * source and active filters, sorted by priority then hits. A rule is
 * never trashed: it deactivates, and Delete is core's hardDelete(),
 * which the cleanup also runs on an unfinished draft after a day.
 */
final class BankRuleRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_bank_rules';
    protected ?string $modelClass = BankRule::class;

    /** No deleted_at; a draft is hidden rather than a view. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        $query->excludeDrafts();
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['pattern'],
            dateFields: ['last_hit_at', 'created_at'],
            defaultSortField: 'priority',
            defaultSortDirection: 'ASC',
        );
    }

    // -- The engine's reads

    /**
     * The active rules for an account or every account, lower priority
     * first, then by id, so two rules at one priority run in the order
     * they were written.
     *
     * @return BankRule[]
     */
    public function findActiveFor(int $accountId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->filter('active', 1)
                ->wherePrepared('(bank_account_id IS NULL OR bank_account_id = %d)', $accountId)
                ->sortBy('priority', 'ASC')
                ->thenBy('id', 'ASC')
        );
    }

    /** One more hit, stamped on the row itself. */
    public function recordHit(int $id): void
    {
        $now = current_time('mysql');

        $this->db->query(
            $this->db->prepare(
                'UPDATE %i SET hit_count = hit_count + 1, last_hit_at = %s, updated_at = %s WHERE id = %d',
                $this->table,
                $now,
                $now,
                $id
            )
        );
    }

    /** The priority a new rule takes: one past the highest (modules/banking.md 4). */
    public function nextPriority(): int
    {
        $max = $this->db->get_var($this->db->prepare('SELECT MAX(priority) FROM %i', $this->table));

        return ((int) $max) + 1;
    }

    /** Finished rules, for the Rules pill. */
    public function countLive(): int
    {
        return $this->executeCount($this->query()->excludeDrafts());
    }

    // -- The list's reads

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $sort  = $this->declaredSort($sort);
        $query = $this->listQuery($filters, $viewMode, $sort);

        $query->sort($sort);
        if ($sort->field === 'priority') {
            $query->thenBy('hit_count', 'DESC');
        }
        $query->paginate($perPage, $page);

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        return $this->executeCount($this->listQuery($filters, $viewMode, null));
    }

    /** The column filters as core expands them and the search over the pattern. */
    private function listQuery(FilterCollection $filters, string $viewMode, ?SortCriteria $sort): QueryBuilder
    {
        $expanded = $filters->expand($this->modelClass);

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);
        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    // -- Refused writes

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A rule is deactivated or deleted, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A rule is deactivated or deleted, never trashed.');
    }
}
