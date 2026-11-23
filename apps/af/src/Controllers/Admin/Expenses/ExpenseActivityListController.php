<?php
// src/Controllers/Admin/Expenses/ExpenseActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;

/**
 * The Expenses activity page (modules/expenses.md 8), reached from
 * the Activity pill on the Expenses page: every expense, bill and
 * trip created, edited, trashed or restored, every payment and credit
 * recorded, applied or voided, every bill voided and every mileage
 * rate change, on the shared activity list. The engine's own posts
 * stay on the Accounting activity page against the entry.
 */
class ExpenseActivityListController extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return ExpenseActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Expense Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-expense-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-expenses-list';
    }

    protected function backLabel(): string
    {
        return 'Expenses';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of expenses, bills and trips: what was added, edited,'
            . ' trashed or restored, each payment and credit recorded, applied or'
            . ' voided, each bill voided, and each change to the mileage rates. What'
            . ' each one posted to the books is on the Accounting activity page.';
    }
}
