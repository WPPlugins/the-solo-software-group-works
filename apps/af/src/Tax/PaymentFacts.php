<?php
// src/Tax/PaymentFacts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What the filing modal's payment section says (modules/taxes.md 4):
 * the amount paid, the day, the account it left (null for Not sure
 * yet, which posts to Undeposited Funds), how, the check number or
 * the payment's own confirmation, and, when the amount differs from
 * the net due, the account the difference is counted as.
 */
final class PaymentFacts
{
    public function __construct(
        public readonly Money $amount,
        public readonly string $paidOn,
        public readonly ?int $paidFromAccountId = null,
        public readonly ?string $method = null,
        public readonly ?string $reference = null,
        public readonly ?int $differenceAccountId = null,
    ) {
    }
}
