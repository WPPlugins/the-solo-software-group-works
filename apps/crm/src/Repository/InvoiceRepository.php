<?php
// src/Repository/InvoiceRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Crm\Database\Tables\CreditNoteTable;
use TSSG\Works\Crm\Database\Tables\InvoiceLineItemTable;
use TSSG\Works\Crm\Database\Tables\PaymentTable;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Money;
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
 * The Due filter's buckets are worked out the same way and for the
 * same reason.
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
     * The main agreement invoice across a proposal chain: of the
     * invoices for any of the given proposals that are not a deposit,
     * not a generated recurring child, and not in a dead state
     * (cancelled / superseded / refunded), the most recent of the
     * earliest proposal that has one. A paid invoice is included --
     * paid selects the credit path, it is not a skip. Used by change
     * order reconciliation and the creation-time recurring disclosure.
     * Returns null when none qualifies.
     *
     * The earliest proposal first, because a delta invoice (a change
     * order's added work, billed apart once the agreement's invoice is
     * paid) is always made from a later change order than the invoice
     * that holds the agreement, and carries no mark of its own. Until
     * pass 5 of the security review the newest invoice of the chain was
     * taken, which after one delta was the delta, and the next change
     * order rebuilt it into the whole agreement: a client who had paid
     * 1,000 and owed 700 was billed 1,700. Among one proposal's own
     * invoices the most recent still leads, which keeps a one-time and
     * a recurring invoice of one proposal deterministic
     * (CHANGE_ORDERS.md).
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
                ->sortBy('proposal_id', 'ASC')
                ->thenBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * The invoices consolidated into each of the given ones, by id, in
     * one read: a merged invoice's originals (snapshot version 3,
     * consolidatedFrom). Trashed originals are included; the ledger
     * reads its own postings for each.
     *
     * @param int[] $ids
     * @return array<int, list<int>> consolidated invoice id => original ids
     */
    public function originalsByConsolidated(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT id, consolidated_into_id
                 FROM %i
                 WHERE consolidated_into_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')
                 ORDER BY id ASC',
                $this->table,
                ...$ids
            )
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->consolidated_into_id][] = (int) $row->id;
        }

        return $out;
    }

    /**
     * The ids of the invoices marked as carried by $carrierId, trashed
     * ones included, for the settle that follows a write to it.
     *
     * @return list<int>
     */
    public function idsCarriedInto(int $carrierId): array
    {
        if ($carrierId <= 0) {
            return [];
        }

        $ids = $this->db->get_col(
            $this->db->prepare('SELECT id FROM %i WHERE carried_into_id = %d', $this->table, $carrierId)
        ) ?: [];

        return array_map('intval', $ids);
    }

    /**
     * A client's invoices whose balance a later invoice carries, each
     * with the reference of the invoice carrying it, oldest first: the
     * carries in effect, which is what carried_into_id marks
     * (InvoiceCarryForward). Live rows on both sides.
     *
     * @return list<array{from: string, into: string}>
     */
    public function carriedForClient(int $clientId): array
    {
        if ($clientId <= 0) {
            return [];
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT e.reference_number AS earlier, c.reference_number AS carrier
                 FROM %i e
                 INNER JOIN %i c ON c.id = e.carried_into_id
                 WHERE e.client_id = %d
                   AND e.deleted_at IS NULL
                   AND e.draft = 0
                   AND c.deleted_at IS NULL
                 ORDER BY e.id ASC',
                $this->table,
                $this->table,
                $clientId
            )
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            if ((string) $row->earlier !== '' && (string) $row->carrier !== '') {
                $out[] = ['from' => (string) $row->earlier, 'into' => (string) $row->carrier];
            }
        }

        return $out;
    }

    /**
     * A client's paid invoices, live and not drafts, oldest first: the
     * ones that can hold credit on account (CreditOnAccountService).
     *
     * @return Invoice[]
     */
    public function findPaidForClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->filter('status', Invoice::STATUS_PAID)
                ->filter('draft', 0)
                ->sortBy('created_at', 'ASC')
        );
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
     * Issued deposits no live invoice uses: live (no draft, no trash),
     * sent, not dead (Invoice::DEAD_STATUSES), and applied to no
     * invoice or to one in the trash, cancelled or superseded. A
     * deposit applied to an unsent invoice is applied. Oldest first,
     * one client's alone when $clientId is given. Raw SQL because the
     * builder joins no table to itself; the parent's columns come
     * back under their own names and are taken off before hydration.
     *
     * @return list<array{invoice: Invoice, parent_state: ?string}>
     *         parent_state null when there is no invoice, else 'trashed', 'cancelled' or 'superseded'
     */
    public function findUnappliedDeposits(?int $clientId = null): array
    {
        $dead = Invoice::DEAD_STATUSES;
        $sql  = "SELECT d.*, p.id AS parent_row_id, p.status AS parent_row_status, p.deleted_at AS parent_row_deleted_at
                 FROM %i d
                 LEFT JOIN %i p ON p.id = d.parent_invoice_id
                 WHERE d.is_deposit = 1
                   AND d.deleted_at IS NULL
                   AND d.draft = 0
                   AND d.status NOT IN (%s, %s, %s, %s)
                   AND (p.id IS NULL OR p.deleted_at IS NOT NULL OR p.status IN (%s, %s))";
        $args = [$this->table, $this->table, Invoice::STATUS_UNSENT, $dead[0], $dead[1], $dead[2], Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED];

        if ($clientId !== null) {
            $sql   .= ' AND d.client_id = %d';
            $args[] = $clientId;
        }

        $sql .= ' ORDER BY d.issue_date ASC, d.id ASC';

        $rows = $this->db->get_results($this->db->prepare($sql, ...$args), ARRAY_A) ?: [];

        $found = [];
        foreach ($rows as $row) {
            $state = null;
            if ($row['parent_row_id'] !== null) {
                $state = $row['parent_row_deleted_at'] !== null ? 'trashed' : (string) $row['parent_row_status'];
            }

            unset($row['parent_row_id'], $row['parent_row_status'], $row['parent_row_deleted_at']);

            $found[] = ['invoice' => $this->hydrateRow($row), 'parent_state' => $state];
        }

        return $found;
    }

    /**
     * Every invoice consolidation superseded, oldest first, trashed or
     * not: the originals whose payments the 3.0.0 upgrade step pairs
     * with the copies earlier versions made
     * (CrmUpgradeSteps::dedupeConsolidatedPayments()).
     *
     * @return Invoice[]
     */
    public function findConsolidatedOriginals(): array
    {
        return $this->execute(
            $this->query()
                ->filter('status', Invoice::STATUS_SUPERSEDED)
                ->where('consolidated_into_id IS NOT NULL')
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The deposits Apply Deposit can offer on one invoice: the
     * client's live deposits (no draft, no trash) that are not dead,
     * not the invoice itself and not already applied to it, oldest
     * first. linked_to is the reference of the live invoice a deposit
     * is applied to now, which a move takes it off, or '' when it is
     * applied to none, or to one in the trash, cancelled or superseded.
     *
     * @return list<array{invoice: Invoice, linked_to: string}>
     */
    public function findApplicableDeposits(int $clientId, int $targetId): array
    {
        $dead = Invoice::DEAD_STATUSES;
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT d.*, p.reference_number AS parent_row_reference, p.status AS parent_row_status, p.deleted_at AS parent_row_deleted_at
                 FROM %i d
                 LEFT JOIN %i p ON p.id = d.parent_invoice_id
                 WHERE d.is_deposit = 1
                   AND d.deleted_at IS NULL
                   AND d.draft = 0
                   AND d.client_id = %d
                   AND d.id <> %d
                   AND d.status NOT IN (%s, %s, %s)
                   AND (d.parent_invoice_id IS NULL OR d.parent_invoice_id <> %d)
                 ORDER BY d.issue_date ASC, d.id ASC",
                $this->table,
                $this->table,
                $clientId,
                $targetId,
                $dead[0],
                $dead[1],
                $dead[2],
                $targetId
            ),
            ARRAY_A
        ) ?: [];

        $found = [];
        foreach ($rows as $row) {
            $live = $row['parent_row_reference'] !== null
                && $row['parent_row_deleted_at'] === null
                && !in_array($row['parent_row_status'], [Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true);

            $linkedTo = $live ? (string) $row['parent_row_reference'] : '';
            unset($row['parent_row_reference'], $row['parent_row_status'], $row['parent_row_deleted_at']);

            $found[] = ['invoice' => $this->hydrateRow($row), 'linked_to' => $linkedTo];
        }

        return $found;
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
     * The repeating sources with a next day on or before $through,
     * soonest first, for the cash outlook's read through
     * BillingSource::recurringAhead(); the generator's own selection
     * (findRecurringDue()) with a later horizon than today.
     *
     * @return Invoice[]
     */
    public function findRecurringScheduled(string $through): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('is_recurring', 1)
                ->where('next_generation_date IS NOT NULL')
                ->filter('next_generation_date', $through, '<=')
                ->sortBy('next_generation_date', 'ASC')
        );
    }

    /**
     * The paid recurring sources whose next date has passed, oldest
     * date first: the streams the generator once passed over, for the
     * 3.0.0 step that holds the ones a full cycle or more behind
     * (CrmUpgradeSteps::holdPaidSourcesLeftBehind()).
     *
     * @return Invoice[]
     */
    public function findPaidSourcesBehind(string $today): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('is_recurring', 1)
                ->filter('status', Invoice::STATUS_PAID)
                ->where('next_generation_date IS NOT NULL')
                ->filter('next_generation_date', $today, '<')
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

    // -- Pagination (synthetic 'past_due' status, the Due buckets)

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        [$filters, $due] = $this->takeDueRange($filters);

        $filters = $filters->expand($this->modelClass);
        $sort    = $this->declaredSort($sort);
        $query   = $this->query();

        $this->scopeForViewMode($query, $viewMode);
        $this->applyNonStatusFilters($query, $filters);
        $this->applyStatusFilter($query, $filters->getValue('status'));
        $this->applyDueRange($query, $due);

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
        [$filters, $due] = $this->takeDueRange($filters);

        $filters = $filters->expand($this->modelClass);
        $query   = $this->query();

        $this->scopeForViewMode($query, $viewMode);
        $this->applyNonStatusFilters($query, $filters);
        $this->applyStatusFilter($query, $filters->getValue('status'));
        $this->applyDueRange($query, $due);

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), null
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->executeCount($query);
    }

    /**
     * Apply every filter except status (handled separately). Each
     * goes in under the collection's own key: a date window is two
     * filters on one column, and handed over by name the second
     * replaced the first, so the window lost its start.
     */
    private function applyNonStatusFilters(
        QueryBuilder $query,
        FilterCollection $filters
    ): void {
        $rest = clone $filters;
        $rest->remove('status');

        $query->filters($rest);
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

        // An invoice whose balance a later one carries waits for
        // nothing (Invoice::settledByCarry()), so it is not past due.
        $query->wherePrepared(
            "due_date IS NOT NULL AND due_date < %s"
            . " AND status IN ({$placeholders})"
            . " AND NOT (carried_into_id IS NOT NULL AND balance_due <= 0.004)",
            current_time('Y-m-d'),
            ...$statuses
        );
    }

    /**
     * The Due filter, taken out of the collection before it expands.
     * Its values are buckets of days past due, not the date presets a
     * `_range` name means everywhere else, and no column is named for
     * it, so it never reaches the builder as a filter. The caller's
     * collection is left as it was, since the paginator hands the
     * same one to the count.
     *
     * @return array{0: FilterCollection, 1: string}
     */
    private function takeDueRange(FilterCollection $filters): array
    {
        $value = $filters->getValue('due_range');
        $rest  = clone $filters;
        $rest->remove('due_range');

        return [$rest, is_string($value) ? trim($value) : ''];
    }

    /**
     * Narrow to the invoices still owed whose due date falls in one
     * aging bucket today (CRM_V2.md 8), which is where an aging
     * report's totals link. Still owed is openReceivables()' rule, an
     * issued invoice with a balance left, and the days are counted
     * past the due date on the site's clock, as Invoice::isOverdue()
     * counts them. An invoice with no due date is not yet due. A
     * value that names no bucket matches nothing: a link that asks
     * for a bucket must not answer with every invoice.
     */
    private function applyDueRange(QueryBuilder $query, string $bucket): void
    {
        if ($bucket === '') {
            return;
        }

        $today = new \DateTimeImmutable(current_time('Y-m-d'));
        $back  = static fn(int $days): string => $today->modify('-' . $days . ' days')->format('Y-m-d');

        $statuses     = Invoice::overdueStatuses();
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));

        $query->wherePrepared(
            "status IN ({$placeholders}) AND balance_due > 0.009",
            ...$statuses
        );

        match ($bucket) {
            Invoice::DUE_NOT_DUE => $query->wherePrepared('(due_date IS NULL OR due_date >= %s)', $back(0)),
            Invoice::DUE_1_30    => $query->wherePrepared('due_date BETWEEN %s AND %s', $back(30), $back(1)),
            Invoice::DUE_31_60   => $query->wherePrepared('due_date BETWEEN %s AND %s', $back(60), $back(31)),
            Invoice::DUE_61_90   => $query->wherePrepared('due_date BETWEEN %s AND %s', $back(90), $back(61)),
            Invoice::DUE_OVER_90 => $query->wherePrepared('due_date < %s', $back(90)),
            default              => $query->where('1 = 0'),
        };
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

    /**
     * The issued invoices a ledger starting on a day would meet,
     * counted for CrmBillingSource::countsFrom(): those dated on or
     * after the day; those dated before it that still owed something
     * on it; and those dated before it that owed nothing by then.
     * Drafts, the trash and the unsent are left out, as the walk
     * leaves them out, and so are cancelled and superseded invoices,
     * which post nothing. What an invoice owed on a past day is read
     * back from today's balance: the payments completed and the
     * credits applied on or after the day are put back, and the
     * refunds that reopened the debt since are taken off. Raw SQL for
     * the two sums per invoice the builder cannot express.
     *
     * @return array{from: int, open_before: int, settled_before: int}
     */
    public function countsFrom(string $date): array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COALESCE(SUM(CASE WHEN t.dated >= %s THEN 1 ELSE 0 END), 0) AS from_count,
                        COALESCE(SUM(CASE WHEN t.dated < %s AND t.owed > 0.009 THEN 1 ELSE 0 END), 0) AS open_before,
                        COALESCE(SUM(CASE WHEN t.dated < %s AND t.owed <= 0.009 THEN 1 ELSE 0 END), 0) AS settled_before
                 FROM (
                     SELECT COALESCE(i.issue_date, DATE(i.updated_at)) AS dated,
                            i.balance_due
                            + COALESCE((
                                SELECT SUM(CASE WHEN p.type = %s THEN ABS(p.amount) WHEN p.refund_kind = %s THEN -ABS(p.amount) ELSE 0 END)
                                FROM %i p
                                WHERE p.invoice_id = i.id AND p.deleted_at IS NULL AND p.status = %s
                                  AND p.refund_credit_note_id IS NULL
                                  AND COALESCE(p.paid_at, p.created_at) >= %s
                            ), 0)
                            + COALESCE((
                                SELECT SUM(c.amount)
                                FROM %i c
                                WHERE c.applied_invoice_id = i.id AND c.status = %s AND c.applied_at >= %s
                            ), 0) AS owed
                     FROM %i i
                     WHERE i.deleted_at IS NULL AND i.draft = 0 AND i.status NOT IN (%s, %s, %s)
                 ) t",
                $date,
                $date,
                $date,
                Payment::TYPE_PAYMENT,
                Payment::REFUND_KIND_REVERSAL,
                PaymentTable::tableName(),
                Payment::STATUS_COMPLETED,
                $date . ' 00:00:00',
                CreditNoteTable::tableName(),
                CreditNote::STATUS_APPLIED,
                $date . ' 00:00:00',
                $this->table,
                Invoice::STATUS_UNSENT,
                Invoice::STATUS_CANCELLED,
                Invoice::STATUS_SUPERSEDED
            ),
            ARRAY_A
        ) ?: [];

        return [
            'from'           => (int) ($row['from_count'] ?? 0),
            'open_before'    => (int) ($row['open_before'] ?? 0),
            'settled_before' => (int) ($row['settled_before'] ?? 0),
        ];
    }

    /**
     * The date of the first issued invoice, Y-m-d, or null while
     * there is none: where a ledger that read everything would start.
     */
    public function earliestIssued(): ?string
    {
        $date = $this->db->get_var(
            $this->db->prepare(
                "SELECT MIN(COALESCE(issue_date, DATE(updated_at))) FROM %i
                 WHERE deleted_at IS NULL AND draft = 0 AND status NOT IN (%s, %s, %s)",
                $this->table,
                Invoice::STATUS_UNSENT,
                Invoice::STATUS_CANCELLED,
                Invoice::STATUS_SUPERSEDED
            )
        );

        return is_string($date) && $date !== '' ? substr($date, 0, 10) : null;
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
     * balance, by client and due date. agingRows() without the
     * invoice's id and the client's name, which is the shape
     * BillingSource hands on.
     *
     * @return list<array{client_id: int, reference: string, due_date: ?string, balance: string}>
     */
    public function openReceivables(): array
    {
        return array_map(static fn(array $row): array => [
            'client_id' => $row['client_id'],
            'reference' => $row['reference'],
            'due_date'  => $row['due_date'],
            'balance'   => $row['balance'],
        ], $this->agingRows());
    }

    // -- Reports (the Books repo's modules/reports.md 5 and 10)

    /**
     * Every issued invoice still owed, with its client's name: what
     * an aging lists, by client and then by due date. Still owed is
     * an invoice sent, viewed or part paid with a balance left, the
     * statuses Invoice::isOverdue() counts.
     *
     * @return list<array{id: int, client_id: int, client: string, reference: string, due_date: ?string, balance: string}>
     */
    public function agingRows(): array
    {
        $statuses     = Invoice::overdueStatuses();
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT i.id, i.client_id, c.title AS client, i.reference_number, i.due_date, i.balance_due
                 FROM %i i
                 LEFT JOIN %i c ON c.id = i.client_id
                 WHERE i.deleted_at IS NULL
                   AND i.draft = 0
                   AND i.status IN ({$placeholders})
                   AND i.balance_due > 0.009
                 ORDER BY i.client_id ASC, i.due_date ASC, i.id ASC",
                $this->table,
                ClientTable::tableName(),
                ...$statuses
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'id'        => (int) $row['id'],
            'client_id' => (int) $row['client_id'],
            'client'    => trim((string) ($row['client'] ?? '')),
            'reference' => (string) ($row['reference_number'] ?? ''),
            'due_date'  => isset($row['due_date']) && $row['due_date'] !== '' ? (string) $row['due_date'] : null,
            'balance'   => number_format((float) $row['balance_due'], 2, '.', ''),
        ], $rows ?: []);
    }

    /**
     * Sales by client over a window of issue dates: the invoices that
     * were issued and still stand, which is every status but unsent,
     * cancelled and superseded. A deposit is left out, since its
     * final invoice carries the sale. invoiced is before tax and
     * without a balance carried in from another invoice, which was
     * invoiced there; paid is what was received toward them, an
     * applied deposit with it; outstanding is what the open ones
     * still owe, tax included.
     *
     * @return list<array{client_id: int, client: string, invoices: int, invoiced: string, paid: string, outstanding: string}> the most invoiced first
     */
    public function salesByClient(string $from, string $to): array
    {
        $open         = Invoice::overdueStatuses();
        $placeholders = implode(', ', array_fill(0, count($open), '%s'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT i.client_id, c.title AS client, COUNT(*) AS invoices,
                        COALESCE(SUM(i.total - i.tax_amount - (
                            SELECT COALESCE(SUM(li.amount), 0) FROM %i li WHERE li.invoice_id = i.id AND li.line_kind = %s
                        )), 0) AS invoiced,
                        COALESCE(SUM(i.amount_paid + i.deposit_applied), 0) AS paid,
                        COALESCE(SUM(CASE WHEN i.status IN ({$placeholders}) THEN i.balance_due ELSE 0 END), 0) AS outstanding
                 FROM %i i
                 LEFT JOIN %i c ON c.id = i.client_id
                 WHERE i.deleted_at IS NULL
                   AND i.draft = 0
                   AND i.is_deposit = 0
                   AND i.status NOT IN (%s, %s, %s)
                   AND i.issue_date BETWEEN %s AND %s
                 GROUP BY i.client_id, c.title
                 ORDER BY invoiced DESC, c.title ASC, i.client_id ASC",
                InvoiceLineItemTable::tableName(),
                AbstractLineItem::KIND_CARRY_FORWARD,
                ...[...$open, $this->table, ClientTable::tableName(), Invoice::STATUS_UNSENT, Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED, $from, $to]
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'client_id'   => (int) $row['client_id'],
            'client'      => trim((string) ($row['client'] ?? '')),
            'invoices'    => (int) $row['invoices'],
            'invoiced'    => (string) $row['invoiced'],
            'paid'        => (string) $row['paid'],
            'outstanding' => (string) $row['outstanding'],
        ], $rows ?: []);
    }

    /**
     * The job each invoice bills: its service where it bills one, else
     * the job made from the proposal it was made from, else none
     * (snapshot version 6). The second is one read for the batch,
     * through the project repository since a job repository's queries
     * span every type. A snapshot's job and a report's are both read
     * here, so the two cannot part.
     *
     * @param  iterable<object> $invoices invoices, or rows carrying id, service_id and proposal_id
     * @return array<int, int> invoice id => job id, an invoice that bills no job left out
     */
    public function jobsBilled(iterable $invoices): array
    {
        $jobs       = [];
        $byProposal = [];

        foreach ($invoices as $invoice) {
            $service  = (int) ($invoice->service_id ?? 0);
            $proposal = (int) ($invoice->proposal_id ?? 0);

            if ($service > 0) {
                $jobs[(int) $invoice->id] = $service;
            } elseif ($proposal > 0) {
                $byProposal[(int) $invoice->id] = $proposal;
            }
        }

        if ($byProposal !== []) {
            $made = (new ProjectRepository())->idsByProposals(array_values($byProposal));
            foreach ($byProposal as $invoiceId => $proposal) {
                if (isset($made[$proposal])) {
                    $jobs[$invoiceId] = $made[$proposal];
                }
            }
        }

        return $jobs;
    }

    /**
     * How many invoices bill a job by jobsBilled()'s rule, whatever
     * their state and the trash among them, since a trashed invoice
     * can be put back: the ones that name it as their service, and
     * the ones made from the proposal it was made from that name no
     * service, while it is the job that proposal's invoices bill. A
     * trashed job that has one stays in the trash
     * (AbstractJob::deleteRefusal()).
     */
    public function countBilling(int $jobId, int $proposalId): int
    {
        if ($jobId <= 0) {
            return 0;
        }

        $count = (int) $this->db->get_var(
            $this->db->prepare('SELECT COUNT(*) FROM %i WHERE service_id = %d', $this->table, $jobId)
        );

        if ($proposalId > 0 && ((new ProjectRepository())->idsByProposals([$proposalId])[$proposalId] ?? 0) === $jobId) {
            $count += (int) $this->db->get_var(
                $this->db->prepare(
                    'SELECT COUNT(*) FROM %i WHERE proposal_id = %d AND (service_id IS NULL OR service_id = 0)',
                    $this->table,
                    $proposalId
                )
            );
        }

        return $count;
    }

    /**
     * What each job was invoiced over a window of issue dates, before
     * tax: the standing invoices that bill it by jobsBilled()'s rule,
     * with a deposit and a balance carried in left out as
     * salesByClient() leaves them. Summed in cents.
     *
     * @return array<int, array{invoiced: string, invoices: int}> job id => what it was invoiced, in as many invoices
     */
    public function jobTotals(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT i.id, i.service_id, i.proposal_id,
                        (i.total - i.tax_amount - (
                            SELECT COALESCE(SUM(li.amount), 0) FROM %i li WHERE li.invoice_id = i.id AND li.line_kind = %s
                        )) AS net
                 FROM %i i
                 WHERE i.deleted_at IS NULL
                   AND i.draft = 0
                   AND i.is_deposit = 0
                   AND i.status NOT IN (%s, %s, %s)
                   AND i.issue_date BETWEEN %s AND %s
                   AND (i.service_id IS NOT NULL OR i.proposal_id IS NOT NULL)",
                InvoiceLineItemTable::tableName(),
                AbstractLineItem::KIND_CARRY_FORWARD,
                $this->table,
                Invoice::STATUS_UNSENT,
                Invoice::STATUS_CANCELLED,
                Invoice::STATUS_SUPERSEDED,
                $from,
                $to
            )
        ) ?: [];

        $jobs  = $this->jobsBilled($rows);
        $cents = [];
        $count = [];
        foreach ($rows as $row) {
            $job = $jobs[(int) $row->id] ?? 0;
            if ($job > 0) {
                $cents[$job] = ($cents[$job] ?? 0) + Money::fromDecimal((string) $row->net, 'USD')->minor();
                $count[$job] = ($count[$job] ?? 0) + 1;
            }
        }

        $out = [];
        foreach ($cents as $job => $minor) {
            $out[$job] = ['invoiced' => Money::ofMinor($minor, 'USD')->toDecimal(), 'invoices' => $count[$job]];
        }

        return $out;
    }

    /**
     * An issued invoice of a client dated a day that still owes an
     * amount: how the move recognises an invoice a person already
     * entered by hand (IMPORT_EXPORT.md, The move). The oldest, where
     * there are two.
     */
    public function findIssuedLike(int $clientId, string $issueDate, float $balance): ?Invoice
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->filter('issue_date', $issueDate)
                ->filter('balance_due', number_format($balance, 2, '.', ''))
                ->where("status NOT IN ('unsent','cancelled','superseded')")
                ->sortBy('id', 'ASC')
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof Invoice ? $rows[0] : null;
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
