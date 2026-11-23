<?php
// src/Expenses/CreditDraft.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What BillService::credit() takes from the vendor credit modal
 * (modules/expenses.md 4): the date, the amount as Money, the
 * category the credit reduces and the reason. Issued and applied to
 * the bill in one transaction; nothing here is stored until then.
 */
final class CreditDraft
{
    public function __construct(
        public readonly string $creditDate,
        public readonly Money $amount,
        public readonly int $accountId,
        public readonly ?string $reason = null,
    ) {
    }
}
