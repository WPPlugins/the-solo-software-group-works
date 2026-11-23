<?php
// src/Tax/YearEnd/ScheduleCFigures.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax\YearEnd;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * A fiscal year on the lines of Schedule C, as ScheduleC::for()
 * answers it (modules/taxes.md 5): each line with its figure, last
 * year's beside it and the accounts behind it; the accounts with a
 * figure and no line; the year's totals by group, which a chart with
 * no tax line shows in the lines' place; and the net profit, which
 * equals the ledger's own profit and loss for the year.
 */
final class ScheduleCFigures
{
    /**
     * @param list<array{line: string, label: string, adds: bool, amount: Money, last: Money, accounts: list<array{id: int, name: string, amount: Money}>}> $lines
     * @param list<array{id: int, name: string, type: string, amount: Money}>                                                                             $unmapped accounts with a figure and no line
     * @param array<string, array{label: string, amount: Money, last: Money}>                                                                             $groups   income, cost_of_sales and expense totals
     */
    public function __construct(
        public readonly int $fiscalYear,
        public readonly array $lines,
        public readonly array $unmapped,
        public readonly array $groups,
        public readonly Money $netProfit,
        public readonly Money $lastNetProfit,
        public readonly bool $hasLines,
        public readonly string $basis = 'accrual',
    ) {
    }
}
