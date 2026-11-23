<?php
// src/Repository/PaymentRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Database\Tables\ClientTable;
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
     * Write-off refunds by invoice, in one read (positive values; an
     * invoice with none is absent): the refunds that closed a debt
     * with the money they returned, which a deposit's snapshot carries
     * as writtenOff.
     *
     * @param int[] $invoiceIds
     * @return array<int, float>
     */
    public function writeOffsByInvoice(array $invoiceIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $invoiceIds))));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT invoice_id, COALESCE(SUM(ABS(amount)), 0) AS written_off
                 FROM %i
                 WHERE invoice_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ")
                   AND type = 'refund'
                   AND status = 'completed'
                   AND refund_kind = 'writeoff'
                 GROUP BY invoice_id",
                $this->table,
                ...$ids
            )
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->invoice_id] = round((float) $row->written_off, 2);
        }

        return $out;
    }

    /**
     * Sum completed refunds of the invoice's own money (positive
     * value): every refund but a row that cashed out a credit note,
     * which the credit accounts for (CreditOnAccountService).
     */
    public function sumOwnRefunds(int $invoiceId): float
    {
        $total = $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(ABS(amount)), 0)
                 FROM %i
                 WHERE invoice_id = %d
                   AND type = 'refund'
                   AND status = 'completed'
                   AND refund_credit_note_id IS NULL",
                $this->table,
                $invoiceId
            )
        );

        return round((float) $total, 2);
    }

    /**
     * The reversal refunds among sumOwnRefunds() (positive value): the
     * money returned without giving back part of the sale. A refund
     * with no kind predates the kinds and reads as a reversal, as
     * sumReopeningRefunds() reads it.
     */
    public function sumOwnReversals(int $invoiceId): float
    {
        $total = $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(ABS(amount)), 0)
                 FROM %i
                 WHERE invoice_id = %d
                   AND type = 'refund'
                   AND status = 'completed'
                   AND refund_credit_note_id IS NULL
                   AND (refund_kind IS NULL OR refund_kind = 'reversal')",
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

    // -- Reports (the Books repo's modules/reports.md 5 and 10)

    /**
     * Money in and out by month over a window, both days inclusive:
     * the completed payments that came through Stripe, the completed
     * ones recorded by hand, and the completed refunds, each a
     * positive figure. A payment counts in the month it was paid, or
     * was written where no paid date was kept. A method is stripe or
     * other and nothing finer, so there is no split by check or cash.
     *
     * @return list<array{month: string, stripe: string, other: string, refunded: string}> oldest month first
     */
    public function receivedByMonth(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT LEFT(COALESCE(paid_at, created_at), 7) AS month,
                        COALESCE(SUM(CASE WHEN type = %s AND method = %s THEN amount ELSE 0 END), 0) AS stripe,
                        COALESCE(SUM(CASE WHEN type = %s AND method <> %s THEN amount ELSE 0 END), 0) AS other,
                        COALESCE(SUM(CASE WHEN type = %s THEN ABS(amount) ELSE 0 END), 0) AS refunded
                 FROM %i
                 WHERE status = %s
                   AND deleted_at IS NULL
                   AND DATE(COALESCE(paid_at, created_at)) BETWEEN %s AND %s
                 GROUP BY month
                 ORDER BY month ASC",
                Payment::TYPE_PAYMENT,
                Payment::METHOD_STRIPE,
                Payment::TYPE_PAYMENT,
                Payment::METHOD_STRIPE,
                Payment::TYPE_REFUND,
                $this->table,
                Payment::STATUS_COMPLETED,
                $from,
                $to
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'month'    => (string) $row['month'],
            'stripe'   => (string) $row['stripe'],
            'other'    => (string) $row['other'],
            'refunded' => (string) $row['refunded'],
        ], $rows ?: []);
    }

    /**
     * The same money by client over the same window: how many
     * completed payments each client made, what came through Stripe,
     * what was recorded by hand and what was refunded. A payment is
     * its invoice's client's. The conditions are receivedByMonth()'s,
     * so the two views of one period add up to the same totals.
     *
     * @return list<array{client_id: int, client: string, payments: int, stripe: string, other: string, refunded: string}> by client id
     */
    public function receivedByClient(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT i.client_id, c.title AS client,
                        COALESCE(SUM(CASE WHEN p.type = %s THEN 1 ELSE 0 END), 0) AS payments,
                        COALESCE(SUM(CASE WHEN p.type = %s AND p.method = %s THEN p.amount ELSE 0 END), 0) AS stripe,
                        COALESCE(SUM(CASE WHEN p.type = %s AND p.method <> %s THEN p.amount ELSE 0 END), 0) AS other,
                        COALESCE(SUM(CASE WHEN p.type = %s THEN ABS(p.amount) ELSE 0 END), 0) AS refunded
                 FROM %i p
                 INNER JOIN %i i ON i.id = p.invoice_id
                 LEFT JOIN %i c ON c.id = i.client_id
                 WHERE p.status = %s
                   AND p.deleted_at IS NULL
                   AND DATE(COALESCE(p.paid_at, p.created_at)) BETWEEN %s AND %s
                 GROUP BY i.client_id, c.title
                 ORDER BY i.client_id ASC",
                Payment::TYPE_PAYMENT,
                Payment::TYPE_PAYMENT,
                Payment::METHOD_STRIPE,
                Payment::TYPE_PAYMENT,
                Payment::METHOD_STRIPE,
                Payment::TYPE_REFUND,
                $this->table,
                InvoiceTable::tableName(),
                ClientTable::tableName(),
                Payment::STATUS_COMPLETED,
                $from,
                $to
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'client_id' => (int) ($row['client_id'] ?? 0),
            'client'    => trim((string) ($row['client'] ?? '')),
            'payments'  => (int) $row['payments'],
            'stripe'    => (string) $row['stripe'],
            'other'     => (string) $row['other'],
            'refunded'  => (string) $row['refunded'],
        ], $rows ?: []);
    }

    // -- The billing source

    /**
     * The payments and refunds a ledger starting on a day would
     * post, and the ones it would never read, counted for
     * CrmBillingSource::countsFrom(): completed rows by the day they
     * were paid, the day the row was created where it has no paid
     * time. The cash leg of a refunded credit note is left out, since
     * the credit's own posting carries it.
     *
     * @return array{from: int, before: int}
     */
    public function countsFrom(string $date): array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COALESCE(SUM(CASE WHEN COALESCE(paid_at, created_at) >= %s THEN 1 ELSE 0 END), 0) AS from_count,
                        COALESCE(SUM(CASE WHEN COALESCE(paid_at, created_at) < %s THEN 1 ELSE 0 END), 0) AS before_count
                 FROM %i
                 WHERE deleted_at IS NULL AND status = %s AND refund_credit_note_id IS NULL",
                $date . ' 00:00:00',
                $date . ' 00:00:00',
                $this->table,
                Payment::STATUS_COMPLETED
            ),
            ARRAY_A
        ) ?: [];

        return [
            'from'   => (int) ($row['from_count'] ?? 0),
            'before' => (int) ($row['before_count'] ?? 0),
        ];
    }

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
