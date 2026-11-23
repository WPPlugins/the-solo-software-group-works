<?php
// src/Repository/BillLineRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\BillTable;
use TSSG\Works\Af\Model\BillLine;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\Traits\HasOrderedChildren;

/**
 * A bill's lines, the ordered children of core's line-item machinery
 * (HasOrderedChildren): read in sort order with the abandoned blank
 * rows pruned, counted, appended and reordered under the bill.
 */
final class BillLineRepository extends AbstractRepository
{
    use HasOrderedChildren;

    protected string $table = 'tssg_af_bill_lines';
    protected ?string $modelClass = BillLine::class;

    /**
     * A blank line stays: the editor's open card is one (a category
     * and an amount not yet typed), and the trait's prune on every
     * read would delete it under the person's hands the moment the
     * bill saved another field. A blank line keeps the bill a draft
     * (its minimum criteria), and the daily cleanup purges a draft
     * with its lines.
     */
    protected function pruneEmpty(int $parentId): void
    {
    }

    protected function parentForeignKey(): string
    {
        return 'bill_id';
    }

    /** The lines' amounts of a bill, as a decimal string for Money. */
    public function sumAmounts(int $billId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM %i WHERE bill_id = %d AND deleted_at IS NULL',
                $this->table,
                $billId
            )
        );
    }

    // -- Billables (modules/expenses.md 5)

    /**
     * A client's billable lines no invoice line has taken, on bills
     * promoted, untrashed and not void, one job's when given, oldest
     * bill first.
     *
     * @return BillLine[]
     */
    public function findUnbilled(int $clientId, ?int $jobId = null): array
    {
        $query = $this->query()
            ->excludeDeleted()
            ->filter('client_ref', $clientId)
            ->where('billable = 1')
            ->where('billed_line_ref IS NULL')
            ->wherePrepared(
                'bill_id IN (SELECT id FROM %i WHERE draft = 0 AND deleted_at IS NULL AND voided_at IS NULL)',
                BillTable::tableName()
            )
            ->sortBy('bill_id', 'ASC');

        if ($jobId !== null) {
            $query->filter('job_ref', $jobId);
        }

        return $this->execute($query);
    }

    /** @return BillLine[] the lines an invoice line took, trashed ones included */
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
}
