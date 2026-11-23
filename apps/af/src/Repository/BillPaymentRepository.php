<?php
// src/Repository/BillPaymentRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\AccountTable;
use TSSG\Works\Af\Database\Tables\BillPaymentAllocationTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Repository\Traits\NumbersByReference;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Bill payments (modules/expenses.md 3). A payment's amount, date,
 * paying account, vendor and method never change once posted: update()
 * throws when one of them is dirty and accepts reference_note, memo
 * and voided_at alone, so the immutability is code, not convention. No
 * draft and no trash: the view modes are off, the soft delete throws,
 * and voided_at is the end. The unapplied reads are what the Apply
 * action and the vendor's balance need; the walk reads changedSince().
 */
final class BillPaymentRepository extends AbstractRepository
{
    use NumbersByReference;
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_bill_payments';
    protected ?string $modelClass = BillPayment::class;

    /** The columns frozen once the payment posts (modules/expenses.md 3). */
    public const FROZEN = ['vendor_id', 'paid_on', 'amount', 'paying_account_id', 'method'];

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference', 'reference_note', 'memo'],
            dateFields: ['paid_on', 'created_at'],
        );
    }

    // -- Lookups

    /**
     * A vendor's payments, newest first, voided ones included unless asked otherwise.
     *
     * @return BillPayment[]
     */
    public function findByVendor(int $vendorId, bool $liveOnly = false): array
    {
        $query = $this->query()
            ->filter('vendor_id', $vendorId)
            ->sortBy('paid_on', 'DESC');

        if ($liveOnly) {
            $query->where('voided_at IS NULL');
        }

        return $this->execute($query);
    }

    /**
     * A vendor's payments not voided whose allocations fall short of
     * the amount, oldest first: what a bill's Apply offers.
     *
     * @return BillPayment[]
     */
    public function findUnappliedByVendor(int $vendorId): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT p.* FROM %i p
                 WHERE p.vendor_id = %d
                   AND p.voided_at IS NULL
                   AND p.amount > (SELECT COALESCE(SUM(a.amount), 0) FROM %i a WHERE a.payment_id = p.id)
                 ORDER BY p.paid_on ASC, p.id ASC",
                $this->table,
                $vendorId,
                BillPaymentAllocationTable::tableName()
            ),
            ARRAY_A
        );

        return array_map(fn(array $row) => $this->hydrateRow($row), $rows ?: []);
    }

    /**
     * The unapplied remainder per vendor for a page of the Vendors
     * list, one grouped read; a vendor with nothing unapplied is absent.
     *
     * @param list<int> $vendorIds
     * @return array<int, string> vendor id => decimal string for Money
     */
    public function sumUnappliedByVendors(array $vendorIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $vendorIds), fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT p.vendor_id, COALESCE(SUM(p.amount - (SELECT COALESCE(SUM(a.amount), 0) FROM %i a WHERE a.payment_id = p.id)), 0) AS total
                 FROM %i p
                 WHERE p.vendor_id IN ($placeholders) AND p.voided_at IS NULL
                 GROUP BY p.vendor_id",
                array_merge([BillPaymentAllocationTable::tableName(), $this->table], $ids)
            ),
            ARRAY_A
        );

        $sums = [];
        foreach ($rows ?: [] as $row) {
            $sums[(int) $row['vendor_id']] = (string) $row['total'];
        }

        return $sums;
    }

    /** What a vendor's payments not voided still hold unapplied, as a decimal string for Money. */
    public function sumUnappliedByVendor(int $vendorId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(p.amount - (SELECT COALESCE(SUM(a.amount), 0) FROM %i a WHERE a.payment_id = p.id)), 0)
                 FROM %i p
                 WHERE p.vendor_id = %d AND p.voided_at IS NULL",
                BillPaymentAllocationTable::tableName(),
                $this->table,
                $vendorId
            )
        );
    }

    /** The payments not voided that settle a bill through an allocation: what the bill's payments refusal counts. */
    public function countLiveForBill(int $billId): int
    {
        return (int) $this->db->get_var(
            $this->db->prepare(
                "SELECT COUNT(DISTINCT p.id) FROM %i p
                 INNER JOIN %i a ON a.payment_id = p.id
                 WHERE a.bill_id = %d AND p.voided_at IS NULL",
                $this->table,
                BillPaymentAllocationTable::tableName(),
                $billId
            )
        );
    }

    // -- 1099 (modules/taxes.md 5)

    /**
     * What each vendor was paid in a window by payments not voided,
     * each payment whole, applied or not: by card when its method is
     * card or it left a credit card account, and everything else,
     * a method left unset among it, as paid.
     *
     * @return array<int, array{paid: string, card: string}> vendor id => decimal strings for Money
     */
    public function sumsByVendorBetween(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT p.vendor_id,
                        COALESCE(SUM(CASE WHEN p.method = %s OR a.subtype = %s THEN p.amount ELSE 0 END), 0) AS card,
                        COALESCE(SUM(CASE WHEN p.method = %s OR a.subtype = %s THEN 0 ELSE p.amount END), 0) AS paid
                 FROM %i p
                 LEFT JOIN %i a ON a.id = p.paying_account_id
                 WHERE p.voided_at IS NULL AND p.paid_on BETWEEN %s AND %s
                 GROUP BY p.vendor_id",
                BillPayment::METHOD_CARD,
                'credit_card',
                BillPayment::METHOD_CARD,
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

    public function update(AbstractModel $model): bool
    {
        foreach (self::FROZEN as $field) {
            if ($model->isDirtyField($field)) {
                throw new LedgerException("A payment's amount, date, account, vendor and method never change once posted; void it and record another.");
            }
        }

        return parent::update($model);
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A payment is voided, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A payment is voided, never trashed.');
    }
}
