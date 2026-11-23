<?php
// src/Expenses/PaymentDraft.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What BillService::recordPayment() takes from the payment modal
 * (modules/expenses.md 4): the date, the amount as Money, the method,
 * the check number or reference, the account the money left and a
 * memo. The allocations travel beside it as a list of bill ids and
 * amounts; nothing here is stored until the service writes the row.
 */
final class PaymentDraft
{
    public function __construct(
        public readonly string $paidOn,
        public readonly Money $amount,
        public readonly string $method,
        public readonly int $payingAccountId,
        public readonly ?string $referenceNote = null,
        public readonly ?string $memo = null,
    ) {
    }
}
