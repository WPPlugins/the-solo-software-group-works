<?php
// src/Repository/CreditNoteRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Database\Tables\InvoiceTable;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for credit notes.
 *
 * Client-scoped queries. Cross-client application is
 * blocked by always requiring client_id in lookups.
 *
 * No draft or deleted_at column -- void is a status, so
 * every record stays in the list. The view-mode scope is a
 * no-op and the list only ever runs the default mode.
 */
final class CreditNoteRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_credit_notes';
    protected ?string $modelClass = CreditNote::class;

    /**
     * No draft or deleted_at column; the void lifecycle is a
     * status, so no view-mode filtering applies.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    /**
     * All credit notes for a client.
     *
     * @return CreditNote[]
     */
    public function findByClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * Available (unapplied) credit notes for a client.
     *
     * @return CreditNote[]
     */
    public function findAvailable(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->filter('client_id', $clientId)
                ->filter('status', CreditNote::STATUS_AVAILABLE)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Sum of available credits for a client.
     */
    public function sumAvailable(int $clientId): float
    {
        $total = $this->aggregate(
            $this->query()
                ->filter('client_id', $clientId)
                ->filter('status', 'available'),
            'SUM',
            'amount'
        );

        return round((float) $total, 2);
    }

    /**
     * Credit notes applied to a specific invoice.
     *
     * @return CreditNote[]
     */
    public function findByAppliedInvoice(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('applied_invoice_id', $invoiceId)
                ->filter('status', CreditNote::STATUS_APPLIED)
                ->sortBy('applied_at', 'ASC')
        );
    }

    /**
     * Credit notes sourced from a specific invoice, optionally filtered
     * by status. Oldest first so a consume runs deterministically.
     *
     * @return CreditNote[]
     */
    public function findBySourceInvoice(int $invoiceId, ?string $status = null): array
    {
        $query = $this->query()
            ->filter('source_invoice_id', $invoiceId);

        if ($status !== null) {
            $query->filter('status', $status);
        }

        return $this->execute($query->sortBy('created_at', 'ASC'));
    }

    /**
     * Live scope-reduction credits sourced from an invoice, in issue
     * order. Voided rows are excluded because a cancelled credit
     * revises nothing; every other status still did, so the revised
     * total survives a refund or an application elsewhere.
     *
     * @return CreditNote[]
     */
    public function findReductions(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('source_invoice_id', $invoiceId)
                ->filter('source_kind', CreditNote::SOURCE_REDUCTION)
                ->filter('status', CreditNote::STATUS_VOIDED, '!=')
                ->sortBy('created_at', 'ASC')
        );
    }

    /** Find a credit note by its memo token. */
    public function findByToken(string $token): ?CreditNote
    {
        return $this->findOneBy('public_token', $token, true);
    }

    /**
     * Sum of applied credits sourced from an invoice and drawn down
     * somewhere else.
     *
     * A credit applied back to the invoice that issued it never left:
     * it only reduced that invoice's own balance, and the cash paid
     * against the reduced balance is refundable in full. A credit
     * applied elsewhere did leave, as value the client received on
     * another invoice, so those dollars cannot also be refunded here.
     * Only the second kind reduces a refundable ceiling.
     */
    public function sumSourcedAppliedElsewhere(int $invoiceId): float
    {
        $total = $this->aggregate(
            $this->query()
                ->filter('source_invoice_id', $invoiceId)
                ->filter('status', CreditNote::STATUS_APPLIED)
                ->wherePrepared(
                    '(applied_invoice_id IS NULL OR applied_invoice_id <> %d)',
                    $invoiceId
                ),
            'SUM',
            'amount'
        );

        return round((float) $total, 2);
    }

    /**
     * Sum of credit notes sourced from a specific invoice in a given
     * status.
     */
    public function sumSourcedFrom(int $invoiceId, string $status): float
    {
        $total = $this->aggregate(
            $this->query()
                ->filter('source_invoice_id', $invoiceId)
                ->filter('status', $status),
            'SUM',
            'amount'
        );

        return round((float) $total, 2);
    }

    /**
     * Count all credit notes (for the list page pill badge).
     */
    public function countAll(): int
    {
        return $this->executeCount($this->query());
    }

    /**
     * Count credit notes for a client (for the client billing
     * panel entry point).
     */
    public function countForClient(int $clientId): int
    {
        return $this->executeCount(
            $this->query()->filter('client_id', $clientId)
        );
    }

    /**
     * One page of credit notes for the export: rows plus the
     * linked invoice's reference (applied first, else source),
     * date-bounded on created_at, optionally scoped to an
     * invoice-id set via either link. Prepared SQL because the
     * dual LEFT JOIN and COALESCE reference do not fit
     * QueryBuilder.
     *
     * @param int[]|null $invoiceIds null = all
     * @return array<int, array<string, ?string>>
     */
    public function exportPage(
        string $dateFrom,
        string $dateTo,
        ?array $invoiceIds,
        int $perPage,
        int $page
    ): array {
        if (is_array($invoiceIds) && empty($invoiceIds)) {
            return [];
        }

        $invoices = InvoiceTable::tableName();

        $where  = ['1=1'];
        $params = [];

        if ($dateFrom !== '') {
            $where[]  = 'cn.created_at >= %s';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'cn.created_at <= %s';
            $params[] = $dateTo;
        }
        if (is_array($invoiceIds)) {
            $ph      = implode(',', array_fill(0, count($invoiceIds), '%d'));
            $where[] = "(cn.applied_invoice_id IN ({$ph}) OR cn.source_invoice_id IN ({$ph}))";
            $ids     = array_map('intval', $invoiceIds);
            $params  = array_merge($params, $ids, $ids);
        }

        $params[] = $perPage;
        $params[] = ($page - 1) * $perPage;

        $sql = "SELECT cn.*, COALESCE(ia.reference_number, isrc.reference_number) AS linked_reference
                FROM %i cn
                LEFT JOIN %i ia   ON ia.id = cn.applied_invoice_id
                LEFT JOIN %i isrc ON isrc.id = cn.source_invoice_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY cn.created_at DESC, cn.id DESC
                LIMIT %d OFFSET %d";

        return $this->db->get_results(
            $this->db->prepare($sql, $this->table, $invoices, $invoices, ...$params),
            ARRAY_A
        ) ?: [];
    }

    // -- The billing source

    /**
     * Credit notes changed after a cursor, oldest change first with
     * the id breaking ties, at most $limit, for CrmBillingSource;
     * raw SQL for the two-column order the builder cannot express.
     * Every note counts: void is a status here, and there is no
     * trash.
     *
     * @return CreditNote[]
     */
    public function changedSince(string $updatedAt, int $afterId, int $limit): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE updated_at > %s OR (updated_at = %s AND id > %d)
                 ORDER BY updated_at ASC, id ASC
                 LIMIT %d",
                $this->table,
                $updatedAt,
                $updatedAt,
                $afterId,
                max(1, $limit)
            ),
            ARRAY_A
        );

        return array_map(fn(array $row) => $this->hydrateRow($row), $rows ?: []);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference_number', 'reason'],
            joins: [],
            dateFields: ['created_at', 'updated_at', 'applied_at', 'refunded_at'],
        );
    }
}
