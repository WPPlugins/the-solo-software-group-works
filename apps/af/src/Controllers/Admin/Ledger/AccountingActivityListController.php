<?php
// src/Controllers/Admin/Ledger/AccountingActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;

/**
 * The ledger's activity page (modules/ledger.md 8), reached from the
 * Activity pill on Accounting: every post and reversal by the engine,
 * every manual entry, lock move, year close and reopen, and every
 * change to the chart, on the shared activity list.
 */
class AccountingActivityListController extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return LedgerActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Accounting Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-accounting-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-accounting';
    }

    protected function backLabel(): string
    {
        return 'Accounting';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of the ledger: what Books posted and reversed'
            . ' on its own, the manual entries, the lock date, year closes'
            . ' and reopens, and every change to the chart of accounts.';
    }
}
