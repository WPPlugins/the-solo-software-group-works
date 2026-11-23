<?php
// src/Reports/Sums.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * The sums every statement and breakdown is written against, once,
 * and asks for by basis (modules/reports.md 5): Ledger\LedgerQuery
 * answers them as the journal posted them, CashBasis as the same
 * journal reads when income counts as it is paid. A report never
 * knows which it holds.
 *
 * Every figure is debits less credits as Money in the ledger's
 * currency, whatever the account's normal side: the report turns it
 * to the side a reader expects. A year-end close and the reversal a
 * reopen posts for it are in neither answer, so a closed year reads
 * what it earned, and Retained Earnings is worked out instead of
 * read.
 */
interface Sums
{
    /** The account a cash view puts Customer Deposits and Customer Credits under: the profit and loss line Deposits and credits not yet applied. Never a row of the chart. */
    public const UNAPPLIED = 0;

    /** What a movement may be split by, beside the account. */
    public const BY = ['client', 'job', 'item', 'vendor', 'tax_part', 'month', 'title'];

    /** The dimensions that are text; every other is an id. */
    public const TEXT = ['month', 'title'];

    /**
     * Net movement over a window, both days inclusive, by account and
     * by whichever of BY the caller names: client (a merged client
     * under the one that survives), job, item, vendor, tax part,
     * month as Y-m, and title, which is a line's description trimmed
     * and lowercased where the line names no item and '' where it
     * names one (what Sales by Item matches an item's name against).
     * A row carries a key for each dimension asked, 0 where a line
     * names none.
     *
     * $where narrows the lines read: 'account' (an id or a list),
     * 'types' (account types), 'client', 'job', 'item', 'vendor',
     * 'kind' (an entry kind).
     *
     * @param  list<string>         $by
     * @param  array<string, mixed> $where
     * @return list<array<string, mixed>> each with account_id and net (Money), and the dimensions asked
     */
    public function movement(string $from, string $to, array $by = [], array $where = []): array;

    /**
     * Every account's balance at the end of a day: a balance sheet
     * account over every line through it, a profit and loss account
     * since the first day of that day's fiscal year, and Retained
     * Earnings with all profit before that year added to its own
     * lines. The answers sum to nothing.
     *
     * @return array<int, Money> account id => debits less credits
     */
    public function balances(string $asOf): array;
}
