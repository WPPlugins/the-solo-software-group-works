<?php
// src/Repository/BillRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the bill and its payments and is thrown to code, caught
// by the dispatch envelope or logged; none is written into HTML.

use TSSG\Works\Af\Database\Tables\BillLineTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Repository\Traits\NumbersByReference;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Bills (modules/expenses.md 3). The All, Drafts and Trash views are
 * core's; the open bills of a vendor, oldest first, are what the
 * payment modal allocates across and what the vendor's balance sums.
 * softDelete() throws the deleteRefusal() sentence, so a bill with
 * payments or one behind the lock date stays whoever asks; the walk
 * reads changedSince().
 */
final class BillRepository extends AbstractRepository
{
    use NumbersByReference;
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_bills';
    protected ?string $modelClass = Bill::class;

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference', 'vendor_invoice_no', 'memo'],
            dateFields: ['bill_date', 'due_date', 'created_at'],
            defaultSortField: 'due_date',
            defaultSortDirection: 'ASC',
        );
    }

    // -- The list's reads

    /** The due windows the Bills tab and the Bills due panel filter by (modules/expenses.md 4 and 10). */
    public const DUE_WINDOWS = [
        'overdue'    => 'Overdue',
        'this_week'  => 'Due in the next 7 days',
        'next_14'    => 'Due in the next 14 days',
        'this_month' => 'Due this month',
    ];

    /**
     * The Bills tab (modules/expenses.md 4): the column filters as
     * core expands them, the due window (overdue, the next seven or
     * fourteen days, this month; each over the open bills), and the
     * job, which is a line's and so a subquery on the lines, both read
     * off the collection before it reaches the builder.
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
        $due      = (string) $expanded->getValue('due', '');
        $job      = (int) $expanded->getValue('job_ref', 0);
        $expanded->remove('due');
        $expanded->remove('job_ref');

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);

        if ($due !== '') {
            $this->whereDue($query, $due);
        }
        if ($job > 0) {
            $query->wherePrepared(
                'id IN (SELECT bill_id FROM %i WHERE job_ref = %d AND deleted_at IS NULL)',
                BillLineTable::tableName(),
                $job
            );
        }

        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    /** The open bills whose due date falls in the window; an unknown window filters nothing. */
    private function whereDue(QueryBuilder $query, string $window): void
    {
        $today = current_time('Y-m-d');
        [$from, $to] = match ($window) {
            'overdue'    => ['', gmdate('Y-m-d', strtotime($today . ' -1 day'))],
            'this_week'  => [$today, gmdate('Y-m-d', strtotime($today . ' +7 days'))],
            'next_14'    => [$today, gmdate('Y-m-d', strtotime($today . ' +14 days'))],
            'this_month' => [gmdate('Y-m-01', strtotime($today)), gmdate('Y-m-t', strtotime($today))],
            default      => [null, null],
        };

        if ($to === null) {
            return;
        }

        $query->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL);
        if ($from !== '') {
            $query->wherePrepared('due_date >= %s', $from);
        }
        $query->wherePrepared('due_date <= %s', $to);
    }

    // -- Lookups

    /**
     * A vendor's bills past draft and untrashed, newest first.
     *
     * @return Bill[]
     */
    public function findByVendor(int $vendorId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('vendor_id', $vendorId)
                ->sortBy('bill_date', 'DESC')
        );
    }

    /**
     * A vendor's standing bills that could be the one a row of
     * another product's aging names (modules/setup.md 5): past
     * draft, untrashed and not voided, carrying the vendor's invoice
     * number given or dated the day given. The move's Unpaid bills
     * card reads them to bring no bill in twice.
     *
     * @return Bill[]
     */
    public function findStandingLike(int $vendorId, string $invoiceNo, string $date): array
    {
        $query = $this->query()
            ->excludeDrafts()
            ->excludeDeleted()
            ->filter('vendor_id', $vendorId)
            ->where('voided_at IS NULL')
            ->sortBy('id', 'ASC');

        if ($invoiceNo !== '' && $date !== '') {
            $query->wherePrepared('(vendor_invoice_no = %s OR bill_date = %s)', $invoiceNo, $date);
        } elseif ($invoiceNo !== '') {
            $query->filter('vendor_invoice_no', $invoiceNo);
        } elseif ($date !== '') {
            $query->filter('bill_date', $date);
        } else {
            return [];
        }

        return $this->execute($query);
    }

    /**
     * A vendor's open bills by due date, the nearest first, for the
     * vendor page's Open bills panel (modules/vendors.md 4).
     *
     * @return Bill[]
     */
    public function findNearestDueByVendor(int $vendorId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('vendor_id', $vendorId)
                ->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL)
                ->sortBy('due_date', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * The open and partial bills whose due date has passed, the
     * longest overdue first: the Bills due panel's Overdue group
     * (modules/expenses.md 10).
     *
     * @return Bill[]
     */
    public function findOverdue(string $today, int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL)
                ->wherePrepared('due_date < %s', $today)
                ->sortBy('due_date', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * How many open and partial bills are due on or before a day and
     * what they still owe, the ones already overdue apart from the
     * rest: the Bills due panel's counts and totals, summed here so
     * neither is read off a list a limit has cut.
     *
     * @return array{overdue: array{count: int, total: string}, upcoming: array{count: int, total: string}}
     */
    public function dueFigures(string $today, string $through): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT (due_date < %s) AS late, COUNT(*) AS bills, COALESCE(SUM(balance_due), 0) AS total
                 FROM %i
                 WHERE draft = 0 AND deleted_at IS NULL AND status IN (%s, %s)
                   AND due_date IS NOT NULL AND due_date <= %s
                 GROUP BY late",
                $today,
                $this->table,
                Bill::STATUS_OPEN,
                Bill::STATUS_PARTIAL,
                $through
            ),
            ARRAY_A
        );

        $figures = [
            'overdue'  => ['count' => 0, 'total' => '0'],
            'upcoming' => ['count' => 0, 'total' => '0'],
        ];
        foreach ($rows ?: [] as $row) {
            $figures[(int) $row['late'] === 1 ? 'overdue' : 'upcoming'] = [
                'count' => (int) $row['bills'],
                'total' => (string) $row['total'],
            ];
        }

        return $figures;
    }

    /**
     * The open and partial bills due from today through the given
     * number of days ahead, the nearest first, for the Books
     * dashboard's Bills due panel (modules/expenses.md 10); a bill
     * already overdue is that panel's other group, findOverdue().
     *
     * @return Bill[]
     */
    public function findDueWithin(int $days, int $limit = 50): array
    {
        $today = current_time('Y-m-d');

        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL)
                ->wherePrepared('due_date >= %s AND due_date <= %s', $today, gmdate('Y-m-d', strtotime($today . ' +' . max(0, $days) . ' days')))
                ->sortBy('due_date', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * A vendor's open and partial bills, oldest first: the order a
     * payment is allocated in (modules/expenses.md 4).
     *
     * @return Bill[]
     */
    public function findOpenByVendor(int $vendorId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('vendor_id', $vendorId)
                ->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL)
                ->sortBy('bill_date', 'ASC')
        );
    }

    public function countOpenByVendor(int $vendorId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('vendor_id', $vendorId)
                ->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL)
        );
    }

    /** The open bills' balance_due of a vendor, as a decimal string for Money. */
    public function sumOpenBalanceByVendor(int $vendorId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(balance_due), 0) FROM %i
                 WHERE vendor_id = %d AND draft = 0 AND deleted_at IS NULL AND status IN (%s, %s)",
                $this->table,
                $vendorId,
                Bill::STATUS_OPEN,
                Bill::STATUS_PARTIAL
            )
        );
    }

    /** Every open and partial bill's balance_due, as a decimal string for Money: the dashboard's Owed to vendors (modules/expenses.md 10). */
    public function sumOpenBalance(): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(balance_due), 0) FROM %i
                 WHERE draft = 0 AND deleted_at IS NULL AND status IN (%s, %s)",
                $this->table,
                Bill::STATUS_OPEN,
                Bill::STATUS_PARTIAL
            )
        );
    }

    /** The open and partial bills whose due date has passed, counted, for the same tile's note. */
    public function countOverdue(string $today): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->wherePrepared('status IN (%s, %s)', Bill::STATUS_OPEN, Bill::STATUS_PARTIAL)
                ->wherePrepared('due_date < %s', $today)
        );
    }

    /**
     * The open bills' balance due per vendor for a page of the Vendors
     * list, one grouped read (modules/vendors.md 4); a vendor with no
     * open bill is absent.
     *
     * @param list<int> $vendorIds
     * @return array<int, string> vendor id => decimal string for Money
     */
    public function sumOpenBalanceByVendors(array $vendorIds): array
    {
        $ids = self::idList($vendorIds);
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT vendor_id, COALESCE(SUM(balance_due), 0) AS total FROM %i
                 WHERE vendor_id IN ($placeholders) AND draft = 0 AND deleted_at IS NULL AND status IN (%s, %s)
                 GROUP BY vendor_id",
                array_merge([$this->table], $ids, [Bill::STATUS_OPEN, Bill::STATUS_PARTIAL])
            ),
            ARRAY_A
        );

        $sums = [];
        foreach ($rows ?: [] as $row) {
            $sums[(int) $row['vendor_id']] = (string) $row['total'];
        }

        return $sums;
    }

    /**
     * The date of each vendor's latest bill, voided ones included
     * since they were entered, for the list's Last bill column.
     *
     * @param list<int> $vendorIds
     * @return array<int, string> vendor id => Y-m-d
     */
    public function lastBillDatesByVendors(array $vendorIds): array
    {
        $ids = self::idList($vendorIds);
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT vendor_id, MAX(bill_date) AS last_date FROM %i
                 WHERE vendor_id IN ($placeholders) AND draft = 0 AND deleted_at IS NULL
                 GROUP BY vendor_id",
                array_merge([$this->table], $ids)
            ),
            ARRAY_A
        );

        $dates = [];
        foreach ($rows ?: [] as $row) {
            if (!empty($row['last_date'])) {
                $dates[(int) $row['vendor_id']] = (string) $row['last_date'];
            }
        }

        return $dates;
    }

    /** @return list<int> the positive ids, each once */
    private static function idList(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn(int $id) => $id > 0)));
    }

    // -- The repeat (round D)

    /**
     * The sources whose Next on has arrived: promoted, untrashed, not void,
     * Repeat on and a date on or before $today, oldest first.
     *
     * @return Bill[]
     */
    public function findRecurringDue(string $today, int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('is_recurring', 1)
                ->where('next_generation_date IS NOT NULL')
                ->where('voided_at IS NULL')
                ->filter('next_generation_date', $today, '<=')
                ->sortBy('next_generation_date', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    // -- Refused writes

    /** A bill with payments, or one behind the lock date, stays whoever asks. */
    public function softDelete(int $id): bool
    {
        $bill    = $this->find($id);
        $refusal = $bill instanceof Bill ? $bill->deleteRefusal() : null;

        if ($refusal !== null) {
            Log::debug('[af] refused: trash of bill ' . $id);
            throw new LedgerException($refusal);
        }

        return parent::softDelete($id);
    }
}
