<?php
// src/Repository/PaymentRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Database\Tables\InvoiceTable;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for payment records.
 *
 * Lookup by invoice, sum computations, Stripe intent
 * matching for webhooks, and refund queries.
 */
final class PaymentRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_payments';
    protected ?string $modelClass = Payment::class;

    /**
     * All payments/refunds for an invoice (all statuses).
     *
     * @return Payment[]
     */
    public function findByInvoice(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('invoice_id', $invoiceId)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Only completed payments/refunds for an invoice.
     *
     * @return Payment[]
     */
    public function findCompletedByInvoice(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('invoice_id', $invoiceId)
                ->filter('status', Payment::STATUS_COMPLETED)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Sum completed payments for an invoice.
     */
    public function sumPayments(int $invoiceId): float
    {
        $total = $this->aggregate(
            $this->query()
                ->filter('invoice_id', $invoiceId)
                ->filter('type', 'payment')
                ->filter('status', 'completed'),
            'SUM',
            'amount'
        );

        return round((float) $total, 2);
    }

    /**
     * Sum completed refunds for an invoice (positive value).
     *
     * Raw SQL: SUM(ABS(amount)) is not expressible via
     * the aggregate helper's single-column interface.
     */
    public function sumRefunds(int $invoiceId): float
    {
        $total = $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(ABS(amount)), 0)
                 FROM %i
                 WHERE invoice_id = %d
                   AND type = 'refund'
                   AND status = 'completed'",
                $this->table,
                $invoiceId
            )
        );

        return round((float) $total, 2);
    }

    /**
     * Sum completed refunds that restore what the client owes
     * (positive value). Write-offs are excluded: the money left,
     * but the obligation went with it, so adding them back would
     * re-bill the client for a refund they were given.
     *
     * Raw SQL for the same reason as sumRefunds: SUM(ABS(amount))
     * is not expressible through the aggregate helper.
     */
    public function sumReopeningRefunds(int $invoiceId): float
    {
        $total = $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(ABS(amount)), 0)
                 FROM %i
                 WHERE invoice_id = %d
                   AND type = 'refund'
                   AND status = 'completed'
                   AND (refund_kind IS NULL OR refund_kind = 'reversal')",
                $this->table,
                $invoiceId
            )
        );

        return round((float) $total, 2);
    }

    /**
     * Find a payment by Stripe payment intent ID.
     * includeDeleted: webhooks must find soft-deleted records.
     */
    public function findByStripePaymentIntent(string $paymentIntentId): ?Payment
    {
        return $this->findOneBy('stripe_payment_intent', $paymentIntentId, true);
    }

    /**
     * Find a payment by Stripe session ID.
     */
    public function findByStripeSessionId(string $sessionId): ?Payment
    {
        return $this->findOneBy('stripe_session_id', $sessionId, true);
    }

    /**
     * Find a refund by Stripe refund ID.
     */
    public function findByStripeRefundId(string $refundId): ?Payment
    {
        return $this->findOneBy('stripe_refund_id', $refundId, true);
    }

    // -- Refund queries

    /**
     * Completed Stripe payments for an invoice.
     *
     * @return Payment[]
     */
    public function findStripePayments(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('invoice_id', $invoiceId)
                ->filter('type', Payment::TYPE_PAYMENT)
                ->filter('method', Payment::METHOD_STRIPE)
                ->filter('status', Payment::STATUS_COMPLETED)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * Maximum refundable amount for an invoice.
     */
    public function refundableAmount(int $invoiceId): float
    {
        return round(max($this->sumPayments($invoiceId) - $this->sumRefunds($invoiceId), 0), 2);
    }

    /**
     * Pending refund requests for an invoice.
     *
     * @return Payment[]
     */
    public function findPendingRefunds(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('invoice_id', $invoiceId)
                ->filter('type', Payment::TYPE_REFUND)
                ->filter('status', Payment::STATUS_PENDING)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * One page of the cash record for the payments export:
     * payment rows joined to their invoice's reference, client,
     * and currency, on non-deleted, non-draft invoices, ordered
     * by the paid_at (fallback created_at) date basis. Prepared
     * SQL lives here because repos own SQL; the join and the
     * COALESCE basis do not fit QueryBuilder.
     *
     * @param int[]|null $invoiceIds null = all invoices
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

        $where  = ['p.deleted_at IS NULL', 'i.deleted_at IS NULL', 'i.draft = 0'];
        $params = [];

        if ($dateFrom !== '') {
            $where[]  = 'COALESCE(p.paid_at, p.created_at) >= %s';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'COALESCE(p.paid_at, p.created_at) <= %s';
            $params[] = $dateTo;
        }
        if (is_array($invoiceIds)) {
            $where[] = 'p.invoice_id IN ('
                . implode(',', array_fill(0, count($invoiceIds), '%d')) . ')';
            $params  = array_merge($params, array_map('intval', $invoiceIds));
        }

        $params[] = $perPage;
        $params[] = ($page - 1) * $perPage;

        $sql = "SELECT p.*, i.reference_number, i.client_id, i.currency
                FROM %i p
                INNER JOIN %i i ON i.id = p.invoice_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY COALESCE(p.paid_at, p.created_at) DESC, p.id DESC
                LIMIT %d OFFSET %d";

        return $this->db->get_results(
            $this->db->prepare($sql, $this->table, $invoices, ...$params),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Refund payment ids keyed by the credit note they refunded,
     * for the credit-notes export's reverse lookup.
     *
     * @param int[] $creditNoteIds
     * @return array<int, int>
     */
    public function refundKeysForCreditNotes(array $creditNoteIds): array
    {
        $creditNoteIds = array_values(array_filter(array_map('intval', $creditNoteIds)));
        if (empty($creditNoteIds)) {
            return [];
        }

        $payments = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared(
                    'refund_credit_note_id IN (' . implode(',', array_fill(0, count($creditNoteIds), '%d')) . ')',
                    ...$creditNoteIds
                )
        );

        $map = [];
        foreach ($payments as $payment) {
            $map[(int) $payment->refund_credit_note_id] ??= (int) $payment->id;
        }

        return $map;
    }

    // -- The billing source

    /**
     * Payments and refunds changed after a cursor, oldest change
     * first with the id breaking ties, at most $limit, for
     * CrmBillingSource; raw SQL for the two-column order the
     * builder cannot express.
     *
     * @return Payment[]
     */
    public function changedSince(string $updatedAt, int $afterId, int $limit): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE deleted_at IS NULL
                   AND (updated_at > %s OR (updated_at = %s AND id > %d))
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
}
