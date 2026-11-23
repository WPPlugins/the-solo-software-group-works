<?php
// src/Model/ExpenseLine.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\ExpenseLineRepository;
use TSSG\Works\Contracts\LocksWithParent;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * One category of an expense with its amount (modules/expenses.md 3
 * and 4): a single-category expense has one line, and Split adds
 * more. A card in the editor driven by core's AbstractLineItemHandler
 * through ExpenseLineHandler. The account is a plain id, 0 while none
 * is chosen, and the expense promotes only once every line has one.
 * Every save settles the parent, so its total, its draft state, its
 * updated_at and its posting follow.
 */
class ExpenseLine extends AbstractModel implements LocksWithParent
{
    use IsOrderedChild;
    use ReadsMoney;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'expense_id'  => 'fk',
            'description' => 'plaintext',
            'amount'      => 'money',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'description' => ['max_length' => 255],
        ];
    }

    protected function editableFields(): array
    {
        return ['account_id', 'description', 'amount'];
    }

    /** The account is a plain column, never null: 0 says none is chosen yet. */
    protected function sanitizeAccountId(mixed $value): int
    {
        return max(0, (int) ($value ?? 0));
    }

    // -- Validation

    /**
     * The parent's lock and billed rules hold for every line field,
     * and its reconciled rule for the two the entry reads: a
     * description is no part of the entry.
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        $refusal = $this->parentRefusal($key !== 'description');
        if ($refusal !== null) {
            return ValidationError::validation($key, $refusal);
        }

        return parent::validateField($key, $value);
    }

    // -- The parent's lock (core's Contracts\LocksWithParent)

    /**
     * Why the expense this line is on takes no change to it, null
     * while it does: the lock date and the billed rule, read from the
     * line's own expense, trashed or not, never from an id a request
     * posted beside it. Until pass 5 of the security review the
     * handler asked the posted expense, so a locked expense's line was
     * removed by naming an open one, and the list handler's trash
     * asked nothing. A change the expense's entry reads ($entryMoves:
     * a line added or removed, its category, its amount, the order)
     * asks the reconciled rule too.
     */
    private function parentRefusal(bool $entryMoves = true): ?string
    {
        $expense = $this->expense_id ? Expense::findAny((int) $this->expense_id) : null;

        if (!$expense instanceof Expense) {
            return null;
        }

        return $expense->lockRefusal() ?? $expense->billedRefusal() ?? ($entryMoves ? ($expense->reconciledRefusal() ?? $expense->reimbursedRefusal(true)) : null);
    }

    public function parentIsLocked(): bool
    {
        return $this->parentRefusal() !== null;
    }

    public function parentLockReason(): string
    {
        return $this->parentRefusal() ?? 'This line cannot be changed.';
    }

    /** A line of a closed expense stays: the sentence the line handler and the list's trash both answer. */
    public function deleteRefusal(): ?string
    {
        return $this->parentRefusal() ?? parent::deleteRefusal();
    }

    /** And none comes back to one. */
    public function restore(): bool
    {
        return $this->parentRefusal() === null && parent::restore();
    }

    public function validateAccountId(mixed $value): true|ValidationError
    {
        return BillLine::validateCategory((int) $value, 'account_id');
    }

    public function validateAmount(mixed $value): true|ValidationError
    {
        return BillLine::validateNotNegative($value, 'amount', 'An amount is a positive figure.');
    }

    // -- Amounts

    public function amount(string $currency): Money
    {
        return self::moneyOf($this->amount, $currency);
    }

    public function displayLabel(): string
    {
        $description = trim((string) ($this->description ?? ''));

        return $description !== '' ? $description : 'New line';
    }

    public function expense(): ?Expense
    {
        return $this->expense_id ? Expense::find((int) $this->expense_id) : null;
    }

    /** No category and nothing on it: the card Split just added, which the next parent read prunes if it stays so. */
    public function isBlank(): bool
    {
        return (int) ($this->account_id ?? 0) <= 0 && self::moneyOf($this->amount, 'USD')->isZero();
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /**
     * A line with something on it settles its expense; a blank one
     * changes no total and no fingerprint, and settling the parent
     * would read the lines through core's pruning findByParent(),
     * which drops a blank row as an abandoned add before the editor
     * has drawn it.
     */
    protected function afterSave(): void
    {
        if ($this->isBlank()) {
            return;
        }

        $this->expense()?->settle();
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return ExpenseLine[] in sort order
     */
    public static function findByExpense(int $expenseId): array
    {
        return static::repo()?->findByParent($expenseId) ?? [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ExpenseLineRepository::class;
    }
}
