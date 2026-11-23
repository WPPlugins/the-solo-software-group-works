<?php
// src/Repository/ExpenseRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the expense and the invoice or lock date that holds it
// and is thrown to code, caught by the dispatch envelope or logged; none
// is written into HTML.

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Database\Tables\AccountTable;
use TSSG\Works\Af\Database\Tables\BillPaymentAllocationTable;
use TSSG\Works\Af\Database\Tables\BillPaymentTable;
use TSSG\Works\Af\Database\Tables\ExpenseLineTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Repository\Traits\NumbersByReference;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Expenses (modules/expenses.md 3). The All, Drafts and Trash views
 * are core's. softDelete() throws the deleteRefusal() sentence, so a
 * billed expense or one behind the lock date stays whoever asks; the
 * walk reads changedSince().
 */
final class ExpenseRepository extends AbstractRepository
{
    use NumbersByReference;
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_expenses';
    protected ?string $modelClass = Expense::class;

    /** The Paid from filter's value for the expenses from a business account that still say Not sure yet (modules/expenses.md 4). */
    public const PAID_FROM_NONE = 'none';

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference', 'payee', 'memo'],
            dateFields: ['expense_date', 'created_at'],
            defaultSortField: 'expense_date',
        );
    }

    // -- The list's reads

    /**
     * The Expenses tab (modules/expenses.md 4): the column filters and
     * the date range as core expands them; the category filter, which
     * is a line's account and so a subquery on the lines; and the Paid
     * from filter's Not sure yet, which is an unset column rather than
     * a value; both read off the collection before it reaches the
     * builder.
     */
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

    private function listQuery(FilterCollection $filters, string $viewMode, ?SortCriteria $sort): QueryBuilder
    {
        $expanded = $filters->expand($this->modelClass);
        $category = (int) $expanded->getValue('category', 0);
        $billing  = (string) $expanded->getValue('billing', '');
        $paidFrom = (string) $expanded->getValue('paid_from_account_id', '');
        $expanded->remove('category');
        $expanded->remove('billing');
        if ($paidFrom === self::PAID_FROM_NONE) {
            $expanded->remove('paid_from_account_id');
        }

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);
        BooksBillables::scopeBilling($query, $billing);

        if ($paidFrom === self::PAID_FROM_NONE) {
            $this->whereUnsettledPaidFrom($query);
        }

        if ($category > 0) {
            $query->wherePrepared(
                'id IN (SELECT expense_id FROM %i WHERE account_id = %d AND deleted_at IS NULL)',
                ExpenseLineTable::tableName(),
                $category
            );
        }

        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    /** The expenses from a business account that still say Not sure yet: Undeposited Funds holds their cash side until an account is picked. */
    private function whereUnsettledPaidFrom(QueryBuilder $query): void
    {
        $query->wherePrepared('paid_by = %s AND (paid_from_account_id IS NULL OR paid_from_account_id = 0)', Expense::PAID_BY_ACCOUNT);
    }

    // -- Lookups

    /**
     * A vendor's expenses past draft and untrashed, newest first.
     *
     * @return Expense[]
     */
    public function findByVendor(int $vendorId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('vendor_id', $vendorId)
                ->sortBy('expense_date', 'DESC')
        );
    }

    // -- The dashboard (modules/expenses.md 10)

    /** The counted expenses dated in a window, summed, as a decimal string for Money: the At a glance row's Spent this month. */
    public function sumTotals(string $from, string $to): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                'SELECT COALESCE(SUM(total), 0) FROM %i
                 WHERE draft = 0 AND deleted_at IS NULL AND expense_date >= %s AND expense_date <= %s',
                $this->table,
                $from,
                $to
            )
        );
    }

    /**
     * The counted expenses from a business account that still say Not
     * sure yet, dated inside a window: the matcher's candidates for a
     * money-out line (modules/banking.md 5), which confirming settles
     * by setting Paid from.
     *
     * @return Expense[]
     */
    public function findPaidFromUnsetBetween(string $from, string $to): array
    {
        $query = $this->query()
            ->excludeDrafts()
            ->excludeDeleted()
            ->wherePrepared('expense_date >= %s AND expense_date <= %s', $from, $to)
            ->sortBy('expense_date', 'ASC');
        $this->whereUnsettledPaidFrom($query);

        return $this->execute($query);
    }

    /** How many counted expenses from a business account still say Not sure yet: the At a glance row's To categorize. */
    public function countPaidFromUnset(): int
    {
        $query = $this->query()->excludeDrafts()->excludeDeleted();
        $this->whereUnsettledPaidFrom($query);

        return $this->executeCount($query);
    }

    // -- A team member's money (round C)

    /**
     * The promoted, untrashed expenses a team member paid for that the
     * payments not voided have not paid back in full, oldest first:
     * what the payment modal lists for their staff vendor.
     *
     * @return Expense[]
     */
    public function findFrontedByUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.* FROM %i e
                 WHERE e.paid_by = %s AND e.paid_by_user_id = %d AND e.draft = 0 AND e.deleted_at IS NULL
                   AND e.total > (
                       SELECT COALESCE(SUM(a.amount), 0) FROM %i a
                       INNER JOIN %i p ON p.id = a.payment_id
                       WHERE a.expense_id = e.id AND p.voided_at IS NULL
                   )
                 ORDER BY e.expense_date ASC, e.id ASC",
                $this->table,
                Expense::PAID_BY_STAFF,
                $userId,
                BillPaymentAllocationTable::tableName(),
                BillPaymentTable::tableName()
            ),
            ARRAY_A
        );

        return array_map(fn(array $row) => $this->hydrateRow($row), $rows ?: []);
    }

    /**
     * What the business still owes each team member for the expenses
     * they fronted, one grouped read; a person owed nothing is absent.
     *
     * @param list<int> $userIds
     * @return array<int, string> user id => decimal string for Money
     */
    public function sumUnreimbursedByUsers(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.paid_by_user_id AS user_id,
                        COALESCE(SUM(e.total - (
                            SELECT COALESCE(SUM(a.amount), 0) FROM %i a
                            INNER JOIN %i p ON p.id = a.payment_id
                            WHERE a.expense_id = e.id AND p.voided_at IS NULL
                        )), 0) AS total
                 FROM %i e
                 WHERE e.paid_by = %s AND e.draft = 0 AND e.deleted_at IS NULL AND e.paid_by_user_id IN ($placeholders)
                 GROUP BY e.paid_by_user_id",
                array_merge([BillPaymentAllocationTable::tableName(), BillPaymentTable::tableName(), $this->table, Expense::PAID_BY_STAFF], $ids)
            ),
            ARRAY_A
        );

        $sums = [];
        foreach ($rows ?: [] as $row) {
            $sums[(int) $row['user_id']] = (string) $row['total'];
        }

        return $sums;
    }

    public function sumUnreimbursedByUser(int $userId): string
    {
        return $this->sumUnreimbursedByUsers([$userId])[$userId] ?? '0';
    }

    // -- Billables (modules/expenses.md 5)

    /**
     * A client's billable expenses no invoice line has taken, promoted
     * and untrashed, one job's when given, oldest first.
     *
     * @return Expense[]
     */
    public function findUnbilled(int $clientId, ?int $jobId = null): array
    {
        $query = $this->query()
            ->excludeDrafts()
            ->excludeDeleted()
            ->filter('client_ref', $clientId)
            ->where('billable = 1')
            ->where('billed_line_ref IS NULL')
            ->sortBy('expense_date', 'ASC');

        if ($jobId !== null) {
            $query->filter('job_ref', $jobId);
        }

        return $this->execute($query);
    }

    /** @return Expense[] the expenses an invoice line took, trashed ones included */
    public function findBilledOn(int $lineRef): array
    {
        return $this->execute($this->query()->filter('billed_line_ref', $lineRef));
    }

    /** Stamps the invoice line on the billable, unbilled rows named; the count stamped. */
    public function markBilled(array $ids, int $lineRef): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return 0;
        }

        $query = $this->query()
            ->where('billable = 1')
            ->where('billed_line_ref IS NULL')
            ->wherePrepared('id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')', ...$ids);

        return $this->executeUpdate($query, ['billed_line_ref' => $lineRef, 'updated_at' => current_time('mysql')]);
    }

    /** Clears the invoice line from every row it stamped; the count released. */
    public function releaseBilled(int $lineRef): int
    {
        return $this->executeUpdate(
            $this->query()->filter('billed_line_ref', $lineRef),
            ['billed_line_ref' => null, 'updated_at' => current_time('mysql')]
        );
    }

    // -- The repeat (round D)

    /**
     * The sources whose Next on has arrived: promoted, untrashed,
     * Repeat on and a date on or before $today, oldest first.
     *
     * @return Expense[]
     */
    public function findRecurringDue(string $today, int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('is_recurring', 1)
                ->where('next_generation_date IS NOT NULL')
                
                ->filter('next_generation_date', $today, '<=')
                ->sortBy('next_generation_date', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    // -- 1099 (modules/taxes.md 5)

    /**
     * What each vendor was paid in a window by expenses that count,
     * promoted and not trashed, whoever's money paid: by card when
     * the method is card or the paying account is a credit card, and
     * everything else, a method left unset among it, as paid.
     *
     * @return array<int, array{paid: string, card: string}> vendor id => decimal strings for Money
     */
    public function sumsByVendorBetween(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.vendor_id,
                        COALESCE(SUM(CASE WHEN e.method = %s OR a.subtype = %s THEN e.total ELSE 0 END), 0) AS card,
                        COALESCE(SUM(CASE WHEN e.method = %s OR a.subtype = %s THEN 0 ELSE e.total END), 0) AS paid
                 FROM %i e
                 LEFT JOIN %i a ON a.id = e.paid_from_account_id
                 WHERE e.draft = 0 AND e.deleted_at IS NULL AND e.vendor_id IS NOT NULL
                   AND e.expense_date BETWEEN %s AND %s
                 GROUP BY e.vendor_id",
                'card',
                'credit_card',
                'card',
                'credit_card',
                $this->table,
                AccountTable::tableName(),
                $from,
                $to
            ),
            ARRAY_A
        );

        $sums = [];
        foreach ($rows ?: [] as $row) {
            $sums[(int) $row['vendor_id']] = ['paid' => (string) $row['paid'], 'card' => (string) $row['card']];
        }

        return $sums;
    }

    // -- Refused writes

    /** A billed expense, or one behind the lock date, stays whoever asks. */
    public function softDelete(int $id): bool
    {
        $expense = $this->find($id);
        $refusal = $expense instanceof Expense ? $expense->deleteRefusal() : null;

        if ($refusal !== null) {
            Log::debug('[af] refused: trash of expense ' . $id);
            throw new LedgerException($refusal);
        }

        return parent::softDelete($id);
    }
}
