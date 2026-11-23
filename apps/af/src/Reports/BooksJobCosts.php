<?php
// src/Reports/BooksJobCosts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\JobCosts;

/**
 * Books' side of the JobCosts contract (modules/reports.md 5),
 * reached by the CRM's Job Profitability report through
 * Apps::provider(JobCosts::class) and declared by AfApp::provides().
 * A job's cost is the cost of sales and expense lines that name it,
 * as posted, over the window asked: the reading Profit by Job makes
 * on accrual, so the two reports agree for the same window.
 *
 * The sum is all that crosses. A person without the Books grant gets
 * null, as does a site where Books setup is not finished, and the CRM
 * then shows the cost typed on the job and says so.
 */
final class BooksJobCosts implements JobCosts
{
    public function costsByJob(array $jobIds, string $from, string $to): ?array
    {
        if (!Access::hasApp(AfApp::SLUG) || !BooksSetup::isLive()) {
            return null;
        }

        $wanted = array_fill_keys(array_filter(array_map('intval', $jobIds), static fn(int $id): bool => $id > 0), true);
        if ($wanted === []) {
            return [];
        }

        $costs = [];
        foreach ((new LedgerQuery())->movement($from, $to, ['job'], ['types' => [Account::TYPE_COST_OF_SALES, Account::TYPE_EXPENSE]]) as $row) {
            $job = (int) $row['job'];
            if (isset($wanted[$job])) {
                $costs[$job] = isset($costs[$job]) ? $costs[$job]->plus($row['net']) : $row['net'];
            }
        }

        return $costs;
    }
}
