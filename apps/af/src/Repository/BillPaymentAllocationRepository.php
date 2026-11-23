<?php
// src/Repository/BillPaymentAllocationRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\BillPaymentTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BillPaymentAllocation;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Payment allocations (modules/expenses.md 3): written whole with
 * their payment by BillService and removed whole when it is voided,
 * so update() and the soft delete throw and deleteByPayment() is the
 * one way rows go. The sums here read a bill's paid figure from the
 * payments not voided, which is what settle() takes off the total.
 */
final class BillPaymentAllocationRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_bill_payment_allocations';
    protected ?string $modelClass = BillPaymentAllocation::class;

    /** The table carries created_at alone; id is the written order. */
    public function query(): QueryBuilder
    {
        return parent::query()->sortBy('id', 'ASC');
    }

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * @return BillPaymentAllocation[]
     */
    public function findByPayment(int $paymentId): array
    {
        return $this->execute($this->query()->filter('payment_id', $paymentId));
    }

    /**
     * @return BillPaymentAllocation[]
     */
    public function findByBill(int $billId): array
    {
        return $this->execute($this->query()->filter('bill_id', $billId));
    }

    /** What the payments not voided have paid back of a team member's expense, as a decimal string for Money (round C). */
    public function sumForExpense(int $expenseId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(a.amount), 0) FROM %i a
                 INNER JOIN %i p ON p.id = a.payment_id
                 WHERE a.expense_id = %d AND p.voided_at IS NULL",
                $this->table,
                BillPaymentTable::tableName(),
                $expenseId
            )
        );
    }

    /** What the payments not voided have put on a bill, as a decimal string for Money. */
    public function sumForBill(int $billId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(a.amount), 0) FROM %i a
                 INNER JOIN %i p ON p.id = a.payment_id
                 WHERE a.bill_id = %d AND p.voided_at IS NULL",
                $this->table,
                BillPaymentTable::tableName(),
                $billId
            )
        );
    }

    /** What a payment's allocations take, as a decimal string for Money. */
    public function sumForPayment(int $paymentId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM %i WHERE payment_id = %d',
                $this->table,
                $paymentId
            )
        );
    }

    /** The one way rows go: with their payment's void, or before BillService rewrites them. */
    public function deleteByPayment(int $paymentId): int
    {
        return $this->executeDelete($this->query()->filter('payment_id', $paymentId));
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('An allocation is written whole with its payment; void the payment and record another.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('An allocation goes with its payment, never on its own.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('An allocation goes with its payment, never on its own.');
    }
}
