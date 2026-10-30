<?php
// src/Repository/InvoiceRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Repository\SearchJoin;

/**
 * Repository for invoices.
 *
 * Lookup queries, recurring invoice queries, and search
 * with cross-table JOIN support.
 *
 * Overrides findPaginated/countFiltered because 'past_due' is a
 * runtime status: overdue is computed from due_date, so the value
 * never appears in the status column and cannot be matched directly.
 */
final class InvoiceRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_invoices';
    protected ?string $modelClass = Invoice::class;

    // -- Lookup queries

    /**
     * The client's invoices that can take a payment now, newest
     * first, at most $limit: the statuses Invoice::canRecordPayment()
     * allows, with a balance left. The field actions panel lists
     * these on every visit opened, so the filter and the cap are the
     * database's, not a walk of the client's whole history.
     *
     * @return Invoice[]
     */
    public function findPayableByClient(int $clientId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->wherePrepared(
                    'status IN (%s, %s, %s, %s)',
                    Invoice::STATUS_UNSENT,
                    Invoice::STATUS_SENT,
                    Invoice::STATUS_VIEWED,
                    Invoice::STATUS_PARTIAL
                )
                ->where('balance_due > 0.009')
                ->sortBy('created_at', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * @return Invoice[]
     */
    public function findByClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * The most recent invoices, newest first. Backs the
     * client sidebar Related panel.
     *
     * @return Invoice[]
     */
    public function findRecentByClient(int $clientId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * Count of a client's non-draft invoices.
     */
    public function countByClient(int $clientId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
        );
    }

    /**
     * @return Invoice[]
     */
    public function findByStatus(string $status): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('status', $status)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * Invoices linked to a proposal.
     *
     * @return Invoice[]
     */
    public function findByProposal(int $proposalId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('proposal_id', $proposalId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * A client's standalone recurring sources: active recurring
     * invoices with no service driving them (a retainer). Backs the
     * service plan collision check, where attaching a plan to a
     * client who already has one of these would open a second
     * stream.
     *
     * @return Invoice[]
     */
    public function findStandaloneRecurringByClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->filter('is_recurring', 1)
                ->where('recurring_service_id IS NULL')
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * The main agreement invoice across a proposal chain: the most
     * recent invoice for any of the given proposals that is not a
     * deposit, not a generated recurring child, and not in a dead
     * state (cancelled / superseded / refunded). A paid invoice is
     * included -- paid selects the credit path, it is not a skip.
     * Used by change order reconciliation and the creation-time
     * recurring disclosure. Returns null when none qualifies.
     */
    public function findMainForProposals(array $proposalIds): ?Invoice
    {
        $ids = array_values(array_filter(array_map('intval', $proposalIds)));
        if (empty($ids)) {
            return null;
        }

        $dead = [
            Invoice::STATUS_CANCELLED,
            Invoice::STATUS_SUPERSEDED,
            Invoice::STATUS_REFUNDED,
        ];

        $idPlaceholders   = implode(',', array_fill(0, count($ids), '%d'));
        $deadPlaceholders = implode(',', array_fill(0, count($dead), '%s'));

        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('is_deposit', 0)
                ->where('recurring_source_id IS NULL')
                ->wherePrepared("proposal_id IN ({$idPlaceholders})", ...$ids)
                ->wherePrepared("status NOT IN ({$deadPlaceholders})", ...$dead)
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Deposit invoices for a parent invoice.
     *
     * @return Invoice[]
     */
    public function findDepositsForParent(int $parentInvoiceId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('parent_invoice_id', $parentInvoiceId)
                ->filter('is_deposit', 1)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Find any invoice linked to a service via
     * recurring_service_id. Does NOT filter on is_recurring
     * so disabled recurring invoices are still found.
     */
    public function findByService(int $serviceId): ?Invoice
    {
        return $this->findOneBy('recurring_service_id', $serviceId);
    }

    /**
     * Every invoice owned by a service (source, generated children,
     * and one-offs all carry service_id), most recent first, capped
     * at $limit. Drafts excluded; the source shows once sent.
     *
     * @return Invoice[]
     */
    public function findRecentByService(int $serviceId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('service_id', $serviceId)
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * Count of every invoice owned by a service.
     */
    public function countByService(int $serviceId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('service_id', $serviceId)
        );
    }

    /**
     * Standalone one-off invoices owned by a service: linked via
     * service_id, not recurring (is_recurring = 0), and not a
     * generated child (no recurring_source_id). Excludes the
     * recurring source and its copies.
     *
     * @return Invoice[]
     */
    public function findOneOffsByService(int $serviceId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('service_id', $serviceId)
                ->filter('is_recurring', 0)
                ->where('recurring_source_id IS NULL')
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * The most recent generated child of a source that is not in a
     * terminal state, the target for appending a one-off charge.
     * Never returns the source itself.
     */
    public function findLatestNonTerminalChild(int $sourceId): ?Invoice
    {
        $terminal = [
            Invoice::STATUS_PAID,
            Invoice::STATUS_CANCELLED,
            Invoice::STATUS_SUPERSEDED,
            Invoice::STATUS_REFUNDED,
        ];
        $placeholders = implode(',', array_fill(0, count($terminal), '%s'));

        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('recurring_source_id', $sourceId)
                ->where($this->db->prepare("status NOT IN ({$placeholders})", ...$terminal))
                ->sortBy('created_at', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    // -- Recurring queries

    /**
     * Recurring invoices due for generation.
     *
     * @return Invoice[]
     */
    public function findRecurringDue(): array
    {
        $today = current_time('Y-m-d');

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('is_recurring', 1)
                ->where('next_generation_date IS NOT NULL')
                ->filter('next_generation_date', $today, '<=')
                ->sortBy('next_generation_date', 'ASC')
        );
    }

    /**
     * Most recently generated invoice from a source.
     */
    public function findLastGeneratedFromSource(int $sourceId): ?Invoice
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('recurring_source_id', $sourceId)
                ->sortBy('created_at', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * All invoices generated from a recurring source.
     *
     * @return Invoice[]
     */
    public function findGeneratedFromSource(int $sourceId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('recurring_source_id', $sourceId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * Invoices paid within the testimonial trigger window.
     * Hard-capped at 500 as a safety net.
     *
     * @return Invoice[]
     */
    public function findPaidInWindow(int $delayDays): array
    {
        $delayDays = max(0, $delayDays);

        $upper = gmdate('Y-m-d H:i:s', strtotime('-' . $delayDays . ' days'));
        $lower = gmdate('Y-m-d H:i:s', strtotime('-' . ($delayDays + 1) . ' days'));

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('status', Invoice::STATUS_PAID)
                ->where('paid_at IS NOT NULL')
                ->wherePrepared('paid_at >= %s', $lower)
                ->wherePrepared('paid_at < %s', $upper)
                ->sortBy('paid_at', 'ASC')
                ->limit(500)
        );
    }

    /**
     * Deposit-invoice reference numbers keyed by parent invoice
     * id, for the Xero preset's "Deposit applied (ref X)"
     * adjustment lines. One query per export batch.
     *
     * @param int[] $parentIds
     * @return array<int, string>
     */
    public function depositChildReferences(array $parentIds): array
    {
        $parentIds = array_values(array_filter(array_map('intval', $parentIds)));
        if (empty($parentIds)) {
            return [];
        }

        $invoices = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('is_deposit', 1)
                ->wherePrepared(
                    'parent_invoice_id IN (' . implode(',', array_fill(0, count($parentIds), '%d')) . ')',
                    ...$parentIds
                )
        );

        $map = [];
        foreach ($invoices as $invoice) {
            $map[(int) $invoice->parent_invoice_id] ??= (string) $invoice->reference_number;
        }

        return $map;
    }

    // -- Pagination (synthetic 'past_due' status)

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
     *
     * 'past_due' resolves to the same rule Invoice::isOverdue()
     * applies at display time: a due date already past, on an invoice
     * still waiting to be settled. Reading the status set off the
     * model keeps the filter and the badge from drifting apart.
     */
    private function applyStatusFilter(
        QueryBuilder $query,
        mixed $value
    ): void {
        $status = is_string($value) ? trim($value) : '';

        if ($status === '') {
            return;
        }

        if ($status !== Invoice::DISPLAY_PAST_DUE) {
            $query->filter('status', $status);
            return;
        }

        $statuses     = Invoice::overdueStatuses();
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));

        $query->wherePrepared(
            "due_date IS NOT NULL AND due_date < %s"
            . " AND status IN ({$placeholders})",
            current_time('Y-m-d'),
            ...$statuses
        );
    }

    // -- The billing source

    /**
     * Invoices changed after a cursor, oldest change first with the
     * id breaking ties, at most $limit, for CrmBillingSource: the
     * live ones (no draft, no trash) that have been issued, since
     * an unsent invoice is not yet a document. Raw SQL because the
     * builder orders by one column, and a page cut inside one
     * second needs the id to order the rest.
     *
     * @return Invoice[]
     */
    public function changedSince(string $updatedAt, int $afterId, int $limit): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE deleted_at IS NULL
                   AND draft = 0
                   AND status <> %s
                   AND (updated_at > %s OR (updated_at = %s AND id > %d))
                 ORDER BY updated_at ASC, id ASC
                 LIMIT %d",
                $this->table,
                Invoice::STATUS_UNSENT,
                $updatedAt,
                $updatedAt,
                $afterId,
                max(1, $limit)
            ),
            ARRAY_A
        );

        return array_map(fn(array $row) => $this->hydrateRow($row), $rows ?: []);
    }

    /**
     * Invoices trashed after a cursor, as id and trash time, oldest
     * first with the id breaking ties, at most $limit. A draft was
     * never a document, and a hard delete leaves no row to report.
     *
     * @return list<array{id: int, deleted_at: string}>
     */
    public function deletedSince(string $deletedAt, int $afterId, int $limit): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, deleted_at FROM %i
                 WHERE deleted_at IS NOT NULL
                   AND draft = 0
                   AND (deleted_at > %s OR (deleted_at = %s AND id > %d))
                 ORDER BY deleted_at ASC, id ASC
                 LIMIT %d",
                $this->table,
                $deletedAt,
                $deletedAt,
                $afterId,
                max(1, $limit)
            ),
            ARRAY_A
        );

        return array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'deleted_at' => (string) $row['deleted_at']],
            $rows ?: []
        );
    }

    /** A live invoice by id: no draft, no trash. */
    public function findLive(int $id): ?Invoice
    {
        $found = $this->execute(
            $this->query()->excludeDeleted()->excludeDrafts()->filter('id', $id)->limit(1)
        );

        return $found[0] ?? null;
    }

    /**
     * Every issued invoice still owed, as a ledger lists its
     * receivables: the client, the reference, the due date and the
     * balance, by client and due date.
     *
     * @return list<array{client_id: int, reference: string, due_date: ?string, balance: string}>
     */
    public function openReceivables(): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT client_id, reference_number, due_date, balance_due FROM %i
                 WHERE deleted_at IS NULL
                   AND draft = 0
                   AND status IN (%s, %s, %s)
                   AND balance_due > 0.009
                 ORDER BY client_id ASC, due_date ASC, id ASC",
                $this->table,
                Invoice::STATUS_SENT,
                Invoice::STATUS_VIEWED,
                Invoice::STATUS_PARTIAL
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'client_id' => (int) $row['client_id'],
            'reference' => (string) ($row['reference_number'] ?? ''),
            'due_date'  => isset($row['due_date']) && $row['due_date'] !== '' ? (string) $row['due_date'] : null,
            'balance'   => number_format((float) $row['balance_due'], 2, '.', ''),
        ], $rows ?: []);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        $clients = ClientTable::tableName();
        $users   = $this->db->users;

        return new SearchConfig(
            columns: ['title', 'reference_number'],
            joins: [
                new SearchJoin('LEFT JOIN %i c ON c.id = t.client_id', $clients, ['c.title']),
                new SearchJoin('LEFT JOIN %i u ON u.ID = t.prepared_by', $users, ['u.display_name']),
            ],
            encodedColumns: ['u.display_name'],
            dateFields: ['created_at', 'updated_at', 'sent_at', 'due_date', 'issue_date'],
        );
    }
}
