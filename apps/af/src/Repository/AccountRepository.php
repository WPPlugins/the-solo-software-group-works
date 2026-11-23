<?php
// src/Repository/AccountRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\JournalLineTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * The chart of accounts. A named account is never deleted, so the
 * soft delete, restore and hard delete throw; it archives through
 * ChartService, which also refuses a system account. The one row
 * that goes is an unnamed draft, which the account page's Discard
 * and core's daily cleanup remove through hardDelete(). Lookups by
 * system_key are how the posting rules find their accounts
 * (LEDGER.md 1.2). Every read but find() skips drafts, so an
 * unnamed account is on no chart and in no picker; the paginated
 * reads, which the Chart tab and its counts come from, list live
 * accounts unless the archived filter (has_archived_at,
 * modules/ledger.md 4) asks for the archived ones.
 */
final class AccountRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_accounts';
    protected ?string $modelClass = Account::class;

    /** The view modes are off: drafts are excluded by every read below, and nothing is trashed. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- The chart's reads

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $showArchived = $filters->has('has_archived_at');
        $filters      = $filters->expand($this->modelClass);
        $sort         = $this->declaredSort($sort);
        $query        = $this->query()->excludeDrafts();

        if (!$showArchived) {
            $query->where('archived_at IS NULL');
        }

        $query->filters($filters)
              ->sort($sort)
              ->paginate($perPage, $page);

        // A term orders the page by the search; a per-type page sorted
        // by code takes the chart's order, since the builder binds a
        // sort column and not the expression codes need.
        if ($filters->has('search')) {
            $ids = $this->searchIds((string) $filters->getValue('search'), $sort);
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        } elseif ($sort->field === 'code' && $filters->has('type')) {
            $ids = $this->codeOrderedIds((string) $filters->getValue('type'), $showArchived, $sort->direction);
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        $showArchived = $filters->has('has_archived_at');
        $filters      = $filters->expand($this->modelClass);
        $query        = $this->query()->excludeDrafts();

        if (!$showArchived) {
            $query->where('archived_at IS NULL');
        }

        $query->filters($filters);

        if ($filters->has('search')) {
            $ids = $this->searchIds((string) $filters->getValue('search'), null);
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $this->executeCount($query);
    }

    /**
     * The ids a term finds, in the search's order: the name and code
     * matches first, then every account whose subtype label carries
     * the term, so "bank" finds the bank accounts by the word on the
     * screen (modules/ledger.md 4).
     *
     * @return list<int>
     */
    private function searchIds(string $term, ?SortCriteria $sort): array
    {
        $ids  = array_map('intval', $this->getSearchOrderedIds($term, $sort));
        $keys = Account::subtypeKeysMatching($term);

        if ($keys === []) {
            return $ids;
        }

        $placeholders = implode(', ', array_fill(0, count($keys), '%s'));
        $more         = $this->db->get_col(
            $this->db->prepare(
                "SELECT id FROM %i WHERE draft = 0 AND subtype IN ($placeholders) ORDER BY name ASC",
                $this->table,
                ...$keys
            )
        );

        return array_values(array_unique(array_merge($ids, array_map('intval', $more ?: []))));
    }

    // -- The chart's groups

    /**
     * Live or archived accounts per type, drafts excluded: the
     * overview's groups, their counts and the Live / Archived toggle
     * read these rather than a capped page (modules/ledger.md 4).
     *
     * @return array<string, int> type => count, every type present
     */
    public function countByType(bool $archived): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT type, COUNT(*) AS n FROM %i WHERE draft = 0 AND archived_at IS " . ($archived ? 'NOT NULL' : 'NULL') . " GROUP BY type",
                $this->table
            ),
            ARRAY_A
        );

        $out = array_fill_keys(array_keys(Account::SUBTYPES), 0);
        foreach ($rows ?: [] as $row) {
            $out[(string) $row['type']] = (int) $row['n'];
        }

        return $out;
    }

    public function countAll(bool $archived): int
    {
        return array_sum($this->countByType($archived));
    }

    /** True once any account carries a code, which is when the chart shows the column and sorts by it. */
    public function anyCoded(): bool
    {
        return (int) $this->db->get_var(
            $this->db->prepare("SELECT COUNT(*) FROM %i WHERE draft = 0 AND code IS NOT NULL AND code <> ''", $this->table)
        ) > 0;
    }

    /**
     * A type's accounts in the chart's order, each sub-account under
     * its parent: code order where codes exist, name order otherwise.
     * With a limit, only the first so many top-level accounts come
     * back, their sub-accounts with them; a sub-account whose parent
     * is not in this view stands on its own. Sorted here rather than
     * in SQL, since the order is an expression the builder cannot
     * bind and a type holds at most a few hundred rows.
     *
     * @return list<array{account: Account, depth: int}>
     */
    public function firstOfType(string $type, bool $archived, ?int $limit = null): array
    {
        $accounts = $this->execute(
            $this->query()
                ->excludeDrafts()
                ->filter('type', $type)
                ->where('archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL'))
        );
        usort($accounts, [self::class, 'compareChart']);

        $present  = [];
        $children = [];
        foreach ($accounts as $account) {
            $present[(int) $account->id] = true;
        }
        $top = [];
        foreach ($accounts as $account) {
            $parent = (int) ($account->parent_id ?? 0);
            if ($parent > 0 && isset($present[$parent])) {
                $children[$parent][] = $account;
            } else {
                $top[] = $account;
            }
        }

        $rows = [];
        foreach ($limit === null ? $top : array_slice($top, 0, $limit) as $parent) {
            $rows[] = ['account' => $parent, 'depth' => 0];
            foreach ($children[(int) $parent->id] ?? [] as $child) {
                $rows[] = ['account' => $child, 'depth' => 1];
            }
        }

        return $rows;
    }

    /**
     * The chart's order: a coded account before an uncoded one, codes
     * in natural order, then names.
     */
    public static function compareChart(Account $a, Account $b): int
    {
        $codeA = trim((string) ($a->code ?? ''));
        $codeB = trim((string) ($b->code ?? ''));

        if ($codeA !== '' || $codeB !== '') {
            if ($codeA === '') {
                return 1;
            }
            if ($codeB === '') {
                return -1;
            }
            $byCode = strnatcasecmp($codeA, $codeB);
            if ($byCode !== 0) {
                return $byCode;
            }
        }

        return strcasecmp((string) $a->name, (string) $b->name);
    }

    /**
     * A type's ids in the chart's code order, for the per-type page's
     * code sort.
     *
     * @return list<int>
     */
    private function codeOrderedIds(string $type, bool $archived, string $direction): array
    {
        $ids = [];
        foreach ($this->firstOfType($type, $archived) as $row) {
            $ids[] = (int) $row['account']->id;
        }

        return strtoupper($direction) === 'DESC' ? array_reverse($ids) : $ids;
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['name', 'code'],
            dateFields: ['created_at', 'updated_at'],
        );
    }

    // -- Lookups

    public function findBySystemKey(string $key): ?Account
    {
        return $this->findOneBy('system_key', $key);
    }

    /**
     * The account that holds a code, archived or not, drafts aside,
     * leaving $exceptId out. The column's collation compares without
     * case and trailing spaces, so "1010" and "1010 " are one code.
     */
    public function findByCode(string $code, ?int $exceptId = null): ?Account
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $query = $this->query()
            ->excludeDrafts()
            ->filter('code', $code)
            ->limit(1);

        if ($exceptId !== null && $exceptId > 0) {
            $query->wherePrepared('id <> %d', $exceptId);
        }

        $rows = $this->execute($query);

        return $rows[0] ?? null;
    }

    /**
     * The live account that carries a name, drafts aside, leaving
     * $exceptId out: what refuses a second live account of the same
     * name (Account::validateName()). The column's collation compares
     * without case and trailing spaces. An archived account keeps its
     * name and does not hold it.
     */
    public function findLiveByName(string $name, ?int $exceptId = null): ?Account
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        $query = $this->query()
            ->excludeDrafts()
            ->filter('name', $name)
            ->where('archived_at IS NULL')
            ->limit(1);

        if ($exceptId !== null && $exceptId > 0) {
            $query->wherePrepared('id <> %d', $exceptId);
        }

        $rows = $this->execute($query);

        return $rows[0] ?? null;
    }

    /** An account by name within a type, archived or not, for the preset's idempotency. */
    public function findByName(string $name, string $type): ?Account
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDrafts()
                ->filter('name', $name)
                ->filter('type', $type)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Every account that still takes lines, by name.
     *
     * @return Account[]
     */
    public function findLive(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->where('archived_at IS NULL')
                ->sortBy('name', 'ASC')
        );
    }

    /** When the chart last changed, as the database stamped it: a rename, a new account, an archive. '' for an empty chart. */
    public function latestChange(): string
    {
        return (string) $this->db->get_var($this->db->prepare('SELECT COALESCE(MAX(updated_at), %s) FROM %i', '', $this->table));
    }

    /**
     * Every account that was ever finished, archived ones with the
     * rest and in no order: a report reads history, and a line stays
     * on the account it was posted to after that account is archived.
     *
     * @return Account[]
     */
    public function findPromoted(): array
    {
        return $this->execute($this->query()->excludeDrafts());
    }

    /**
     * Every finished account in the chart's order, type by type as
     * Account::TYPE_LABELS lists them, each sub-account under its
     * parent, live and archived together: the order every statement
     * lists its rows in.
     *
     * @return list<array{account: Account, depth: int}>
     */
    public function chartOrder(): array
    {
        $byType = [];
        foreach ($this->findPromoted() as $account) {
            $byType[(string) $account->type][] = $account;
        }

        $rows = [];
        foreach (array_keys(Account::TYPE_LABELS) as $type) {
            $accounts = $byType[$type] ?? [];
            usort($accounts, [self::class, 'compareChart']);

            $present  = [];
            $children = [];
            foreach ($accounts as $account) {
                $present[(int) $account->id] = true;
            }
            foreach ($accounts as $account) {
                $parent = (int) ($account->parent_id ?? 0);
                if ($parent > 0 && isset($present[$parent])) {
                    $children[$parent][] = $account;
                }
            }
            foreach ($accounts as $account) {
                $parent = (int) ($account->parent_id ?? 0);
                if ($parent > 0 && isset($present[$parent])) {
                    continue;
                }
                $rows[] = ['account' => $account, 'depth' => 0];
                foreach ($children[(int) $account->id] ?? [] as $child) {
                    $rows[] = ['account' => $child, 'depth' => 1];
                }
            }
        }

        return $rows;
    }

    /**
     * @return Account[]
     */
    public function findByType(string $type, bool $includeArchived = false): array
    {
        $query = $this->query()
            ->excludeDrafts()
            ->filter('type', $type)
            ->sortBy('name', 'ASC');

        if (!$includeArchived) {
            $query->where('archived_at IS NULL');
        }

        return $this->execute($query);
    }

    /**
     * @return Account[]
     */
    public function findChildren(int $parentId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->filter('parent_id', $parentId)
                ->sortBy('name', 'ASC')
        );
    }

    /**
     * Every sub-account, live or archived, drafts excluded: the chart
     * reads them once to roll each parent's figure up
     * (LedgerQuery::familyFigureOf()).
     *
     * @return Account[]
     */
    public function findSubAccounts(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->where('parent_id IS NOT NULL')
        );
    }

    /** True once a journal line names the account, which is what makes it archive rather than delete. */
    public function hasLines(int $accountId): bool
    {
        $lines = JournalLineTable::tableName();

        $count = $this->db->get_var(
            $this->db->prepare(
                "SELECT COUNT(*) FROM %i WHERE account_id = %d",
                $lines,
                $accountId
            )
        );

        return (int) $count > 0;
    }

    // -- Refused writes

    public function softDelete(int $id): bool
    {
        throw new LedgerException('An account is archived, never deleted.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('An account is archived, never deleted.');
    }

    /**
     * An unnamed draft is the one row the chart lets go: the account
     * page's Discard removes it on the spot and core's daily cleanup
     * (CleanupDraftRecords) purges one left for a day. A named
     * account, or one a line has reached, archives instead.
     */
    public function hardDelete(int $id): bool
    {
        $account = $this->find($id);

        if (!$account instanceof Account || !$account->isDraft() || $this->hasLines($id)) {
            throw new LedgerException('An account is archived, never deleted.');
        }

        return parent::hardDelete($id);
    }
}
