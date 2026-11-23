<?php
// src/Handlers/ExpenseLineHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Components\DocumentLines;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\ExpenseLine;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Handlers\AbstractLineItemHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;

/**
 * The expense editor's line cards (modules/expenses.md 6), core's
 * AbstractLineItemHandler over ExpenseLine: save, add, delete, undo
 * delete and reorder, each settling the expense so its total, its
 * draft state and its posting follow (afterDelete and afterRestore
 * settle what the model's own save hook cannot see). A locked or
 * billed expense refuses every line action with its sentence before
 * anything moves. A new card renders through x-tssg.document-lines'
 * card, so the handler and the editor draw the same markup.
 */
final class ExpenseLineHandler extends AbstractLineItemHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_expense_line';
    }

    protected static function actions(): array
    {
        return ['tssg_af_expense_line' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return ExpenseLine::class;
    }

    protected static function parentIdName(): string
    {
        return 'expense_id';
    }

    protected static function childIdName(): string
    {
        return 'line_id';
    }

    protected static function maxChildren(): int
    {
        return 50;
    }

    protected static function childLabel(): string
    {
        return 'line';
    }

    protected static function rowPlaceholder(): string
    {
        return 'e.g. Lumber';
    }

    // -- Routing

    /** The parent's lock and billed rules hold for every line action, before the base routes it. */
    public static function route(): array
    {
        $expense = self::parentOfRequest();
        if ($expense instanceof Expense) {
            $refusal = $expense->lockRefusal() ?? $expense->billedRefusal();
            if ($refusal !== null) {
                throw new AjaxException($refusal, 400);
            }
        }

        return parent::route();
    }

    /**
     * The expense the posted line belongs to, trashed line or not;
     * for an add or a reorder, which name no line, the expense the
     * request names. The line's own expense comes first: an expense
     * id posted beside a line id is not what is about to change.
     */
    private static function parentOfRequest(): ?Expense
    {
        $lineId = self::optionalInt(self::childIdName());
        $line   = $lineId > 0 ? ExpenseLine::findAny($lineId) : null;

        if ($line instanceof ExpenseLine) {
            return $line->expense_id ? Expense::findAny((int) $line->expense_id) : null;
        }

        $expenseId = self::optionalInt(self::parentIdName());

        return $expenseId > 0 ? Expense::find($expenseId) : null;
    }

    // -- Hooks

    /**
     * A new card starts with nothing on it; the account is a plain
     * column, 0 while unset. The first card of an expense that already
     * names a vendor starts on the vendor's default category
     * (modules/vendors.md 4), as the editor fills a card the moment a
     * vendor is picked; a card Split adds is the person's to categorise.
     */
    protected static function initChild(object $child, int $parentId, int $sortOrder): void
    {
        parent::initChild($child, $parentId, $sortOrder);

        $child->account_id = self::firstCardCategory($parentId);
        $child->amount     = '0.00';
    }

    /** The vendor's default category for the first card of an expense with a vendor, else 0. */
    private static function firstCardCategory(int $expenseId): int
    {
        $expense = Expense::find($expenseId);
        if (!$expense instanceof Expense || (int) ($expense->vendor_id ?? 0) <= 0 || ExpenseLine::findByExpense($expenseId) !== []) {
            return 0;
        }

        return Vendor::find((int) $expense->vendor_id)?->defaultCategoryId() ?? 0;
    }

    /** The new card as the editor draws every card. */
    protected static function renderNewRow(object $child): string
    {
        return tssg_works_render_view('admin.modules.expenses.partials.document-line', DocumentLines::rowData($child, DocumentLines::KIND_EXPENSE));
    }

    protected static function afterSave(object $child, string $field, array $payload): array
    {
        return self::withTotals($child, $payload);
    }

    protected static function afterAdd(object $child, int $existingCount, array $payload): array
    {
        return self::withTotals($child, $payload);
    }

    /** The model's save hook settled the parent on a save; a delete or an undo is a repository write, so the parent is settled here. */
    protected static function afterDelete(object $child, array $payload): array
    {
        $expense = $child instanceof ExpenseLine ? $child->expense() : null;
        $expense?->settle();

        return self::withTotals($child, $payload);
    }

    protected static function afterReorder(int $parentId, array $payload): array
    {
        $expense = Expense::find($parentId);
        if ($expense instanceof Expense) {
            $payload += self::totals($expense);
        }

        return $payload;
    }

    private static function withTotals(object $child, array $payload): array
    {
        $expense = $child instanceof ExpenseLine ? $child->expense() : null;
        $payload += ['amount' => (string) ($child->amount ?? '0')];

        return $expense instanceof Expense ? $payload + self::totals($expense) : $payload;
    }

    /** The figures the editor paints after a line changed: the total, the state and the reference a promotion assigned. */
    private static function totals(Expense $expense): array
    {
        $expense = Expense::find((int) $expense->id) ?? $expense;

        return [
            'total'     => FormatUtils::currency($expense->total()->toDecimal(), $expense->currency()),
            'is_draft'  => $expense->isDraft(),
            'reference' => (string) ($expense->reference ?? ''),
            'title'     => $expense->displayTitle(),
        ];
    }
}
