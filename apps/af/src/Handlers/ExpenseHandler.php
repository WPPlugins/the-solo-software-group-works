<?php
// src/Handlers/ExpenseHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Expenses\ExpenseService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The expense editor's one action of its own (modules/expenses.md 6):
 * Discard on an unfinished draft, which goes for good with its lines.
 * The fields autosave through core's ModelSaveHandler and the lines
 * through ExpenseLineHandler; Trash is the list's and the header's
 * through ListHandler, where deleteRefusal() answers.
 */
final class ExpenseHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_expense';
    }

    protected static function actions(): array
    {
        return ['tssg_af_expense_discard' => 'discard'];
    }

    /** POST: expense_id. */
    public static function discard(): array
    {
        $expense = self::requireModel(Expense::class, 'expense_id');

        try {
            (new ExpenseService())->discard($expense, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Expense discarded.', 'url' => admin_url('admin.php?page=tssg-expenses-list')];
    }
}
