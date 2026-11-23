<?php
// src/Repository/BankAccountRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the account it is about and is thrown to code, caught
// by the dispatch envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BankAccount;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Bank accounts (modules/banking.md 3). The list is the accounts
 * list's: live rows by nickname, with the Live / Archived
 * toggle, the kind, source and due filters and a search over the
 * nickname and institution; a draft is hidden rather than a view,
 * since an unnamed account is nothing. An account archives and is
 * never trashed, so softDelete() throws the deleteRefusal() sentence
 * for every caller, and the ledger account locks once a line stands
 * on it: update() throws when account_id moves on a row with lines.
 */
final class BankAccountRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_bank_accounts';
    protected ?string $modelClass = BankAccount::class;

    /** No deleted_at; a draft is hidden rather than a view. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        $query->excludeDrafts();
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['nickname', 'institution', 'last4'],
            dateFields: ['imported_through', 'created_at'],
            defaultSortField: 'nickname',
            defaultSortDirection: 'ASC',
        );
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

        $query->sort($sort)->paginate($perPage, $page);

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        return $this->executeCount($this->listQuery($filters, $viewMode, null));
    }

    /**
     * The list's query: named rows, the Live / Archived switch, the
     * due window (due now, this week, not due) read off the collection
     * before it reaches the builder, then the column filters and the
     * search.
     */
    private function listQuery(FilterCollection $filters, string $viewMode, ?SortCriteria $sort): QueryBuilder
    {
        $showArchived = $filters->has('has_archived_at');
        $due          = (string) $filters->getValue('due', '');
        $expanded     = $filters->expand($this->modelClass);
        $expanded->remove('due');

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);

        if (!$showArchived) {
            $query->where('archived_at IS NULL');
        }

        $today = current_time('Y-m-d');
        if ($due === 'now') {
            $query->wherePrepared('statement_due_on IS NOT NULL AND statement_due_on <= %s', $today);
        } elseif ($due === 'week') {
            $query->wherePrepared('statement_due_on IS NOT NULL AND statement_due_on <= %s', gmdate('Y-m-d', strtotime($today . ' +7 days')));
        } elseif ($due === 'none') {
            $query->wherePrepared('(statement_due_on IS NULL OR statement_due_on > %s)', $today);
        }

        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    /** The Live / Archived toggle's counts: named accounts on each side. */
    public function countLive(): int
    {
        return $this->executeCount($this->query()->excludeDrafts()->where('archived_at IS NULL'));
    }

    public function countArchived(): int
    {
        return $this->executeCount($this->query()->excludeDrafts()->where('archived_at IS NOT NULL'));
    }

    // -- Lookups

    /**
     * Named, unarchived accounts by nickname, the list's own order:
     * what the pickers, the Cash panel, the matcher's transfer finder
     * and the import page's select read.
     *
     * @return BankAccount[]
     */
    public function findLive(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->where('archived_at IS NULL')
                ->sortBy('nickname', 'ASC')
        );
    }

    /**
     * The live accounts a task pulls: every source but the file.
     *
     * @return BankAccount[]
     */
    public function findScheduled(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->where('archived_at IS NULL')
                ->wherePrepared('source <> %s', BankAccount::SOURCE_FILE)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The live file accounts whose statement is due on or before a day,
     * with a cadence, for the Cash panel and the list's due figure.
     *
     * @return BankAccount[]
     */
    public function findDue(string $today): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->where('archived_at IS NULL')
                ->wherePrepared('source = %s AND import_cadence <> %s AND statement_due_on IS NOT NULL AND statement_due_on <= %s', BankAccount::SOURCE_FILE, BankAccount::CADENCE_NONE, $today)
                ->sortBy('statement_due_on', 'ASC')
        );
    }

    /** The Stripe row, the one processor account, or null until Stripe keys are on the site. */
    public function findProcessorRow(): ?BankAccount
    {
        $rows = $this->execute($this->query()->filter('kind', BankAccount::KIND_PROCESSOR)->limit(1));

        return $rows[0] ?? null;
    }

    /** The bank row behind a ledger account, drafts included, or null. */
    public function findByLedgerAccount(int $accountId): ?BankAccount
    {
        if ($accountId <= 0) {
            return null;
        }

        $rows = $this->execute($this->query()->filter('account_id', $accountId)->limit(1));

        return $rows[0] ?? null;
    }

    /**
     * The live accounts' ledger account ids, keyed by bank account id:
     * what the matcher reads once to tell a transfer's far leg from a
     * manual entry's.
     *
     * @return array<int, int> bank account id => ledger account id
     */
    public function ledgerAccountIds(): array
    {
        $map = [];
        foreach ($this->findLive() as $account) {
            if ((int) ($account->account_id ?? 0) > 0) {
                $map[(int) $account->id] = (int) $account->account_id;
            }
        }

        return $map;
    }

    // -- Refused writes

    /** The ledger account locks once a line stands on the row ("Lines are on this account"). */
    public function update(AbstractModel $model): bool
    {
        if ($model->isDirtyField('account_id') && (new BankLineRepository())->countForAccount((int) $model->id) > 0) {
            throw new LedgerException('Lines are on this account');
        }

        return parent::update($model);
    }

    /** An account archives and is never trashed (modules/banking.md 3). */
    public function softDelete(int $id): bool
    {
        $account = $this->find($id);

        throw new LedgerException(($account instanceof BankAccount ? $account->displayTitle() : 'An account') . ' is archived, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('An account is archived and restored from its page, never trashed.');
    }
}
