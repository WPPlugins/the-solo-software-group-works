<?php
// src/Repository/VendorCreditRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\Traits\NumbersByReference;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Vendor credits (modules/expenses.md 3). A credit's amount, date,
 * account and vendor are frozen once posted: update() throws when one
 * of them is dirty and lets status, applied_bill_id, applied_at,
 * voided_at and reason move. No draft and no trash: the view modes are
 * off, the soft delete throws, and voided_at is the end. The available
 * reads are what a bill's Apply offers and the vendor's balance
 * counts; the applied sum is what settle() takes off a bill; the walk
 * reads changedSince().
 */
final class VendorCreditRepository extends AbstractRepository
{
    use NumbersByReference;
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_vendor_credits';
    protected ?string $modelClass = VendorCredit::class;

    /** The columns frozen once the credit posts (modules/expenses.md 3). */
    public const FROZEN = ['vendor_id', 'credit_date', 'amount', 'account_id'];

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference', 'reason'],
            dateFields: ['credit_date', 'created_at'],
        );
    }

    // -- Lookups

    /**
     * A vendor's credits, newest first, voided ones included unless asked otherwise.
     *
     * @return VendorCredit[]
     */
    public function findByVendor(int $vendorId, bool $liveOnly = false): array
    {
        $query = $this->query()
            ->filter('vendor_id', $vendorId)
            ->sortBy('credit_date', 'DESC');

        if ($liveOnly) {
            $query->where('voided_at IS NULL');
        }

        return $this->execute($query);
    }

    /**
     * A vendor's credit of a day and an amount that is not voided:
     * what the move reads to hold no credit twice (modules/setup.md
     * 5).
     */
    public function findStanding(int $vendorId, string $date, string $amount): ?VendorCredit
    {
        $rows = $this->execute(
            $this->query()
                ->filter('vendor_id', $vendorId)
                ->filter('credit_date', $date)
                ->filter('amount', $amount)
                ->where('voided_at IS NULL')
                ->sortBy('id', 'ASC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * A vendor's credits still available, oldest first.
     *
     * @return VendorCredit[]
     */
    public function findAvailableByVendor(int $vendorId): array
    {
        return $this->execute(
            $this->query()
                ->filter('vendor_id', $vendorId)
                ->filter('status', VendorCredit::STATUS_AVAILABLE)
                ->where('voided_at IS NULL')
                ->sortBy('credit_date', 'ASC')
        );
    }

    /**
     * The available credits per vendor for a page of the Vendors list,
     * one grouped read; a vendor with none is absent.
     *
     * @param list<int> $vendorIds
     * @return array<int, string> vendor id => decimal string for Money
     */
    public function sumAvailableByVendors(array $vendorIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $vendorIds), fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT vendor_id, COALESCE(SUM(amount), 0) AS total FROM %i
                 WHERE vendor_id IN ($placeholders) AND status = %s AND voided_at IS NULL
                 GROUP BY vendor_id",
                array_merge([$this->table], $ids, [VendorCredit::STATUS_AVAILABLE])
            ),
            ARRAY_A
        );

        $sums = [];
        foreach ($rows ?: [] as $row) {
            $sums[(int) $row['vendor_id']] = (string) $row['total'];
        }

        return $sums;
    }

    /** The available credits of a vendor, as a decimal string for Money. */
    public function sumAvailableByVendor(int $vendorId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM %i WHERE vendor_id = %d AND status = %s AND voided_at IS NULL',
                $this->table,
                $vendorId,
                VendorCredit::STATUS_AVAILABLE
            )
        );
    }

    /**
     * The credits applied to a bill and not voided.
     *
     * @return VendorCredit[]
     */
    public function findAppliedToBill(int $billId): array
    {
        return $this->execute(
            $this->query()
                ->filter('applied_bill_id', $billId)
                ->filter('status', VendorCredit::STATUS_APPLIED)
                ->where('voided_at IS NULL')
                ->sortBy('credit_date', 'ASC')
        );
    }

    /** What the credits applied to a bill take off it, as a decimal string for Money. */
    public function sumAppliedForBill(int $billId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM %i WHERE applied_bill_id = %d AND status = %s AND voided_at IS NULL',
                $this->table,
                $billId,
                VendorCredit::STATUS_APPLIED
            )
        );
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        foreach (self::FROZEN as $field) {
            if ($model->isDirtyField($field)) {
                throw new LedgerException("A credit's amount, date, account and vendor never change once posted; void it and issue another.");
            }
        }

        return parent::update($model);
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A vendor credit is voided, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A vendor credit is voided, never trashed.');
    }
}
