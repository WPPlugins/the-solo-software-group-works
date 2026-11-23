<?php
// src/Repository/ExpenseLineRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\ExpenseLine;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\Traits\HasOrderedChildren;

/**
 * An expense's lines, the ordered children of core's line-item
 * machinery (HasOrderedChildren): read in sort order with the
 * abandoned blank rows pruned, counted, appended and reordered under
 * the expense.
 */
final class ExpenseLineRepository extends AbstractRepository
{
    use HasOrderedChildren;

    protected string $table = 'tssg_af_expense_lines';
    protected ?string $modelClass = ExpenseLine::class;

    /**
     * A blank line stays: the editor's open card is one (a category
     * and an amount not yet typed), and the trait's prune on every
     * read would delete it under the person's hands the moment the
     * expense saved another field. A blank line keeps the expense a draft
     * (its minimum criteria), and the daily cleanup purges a draft
     * with its lines.
     */
    protected function pruneEmpty(int $parentId): void
    {
    }

    protected function parentForeignKey(): string
    {
        return 'expense_id';
    }

    /** The lines' amounts of an expense, as a decimal string for Money. */
    /**
     * The live lines of a page of expenses, each expense's in order,
     * for the list's Category cell (modules/expenses.md 4).
     *
     * @param list<int> $expenseIds
     * @return ExpenseLine[]
     */
    public function findByParents(array $expenseIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $expenseIds), fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->where($this->db->prepare("expense_id IN ($placeholders)", ...$ids))
                ->sortBy('sort_order', 'ASC')
        );
    }

    public function sumAmounts(int $expenseId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM %i WHERE expense_id = %d AND deleted_at IS NULL',
                $this->table,
                $expenseId
            )
        );
    }
}
