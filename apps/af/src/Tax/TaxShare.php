<?php
// src/Tax/TaxShare.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * One journal line of a document's tax (modules/taxes.md 5): the part
 * it belongs to, the agency's sub-account the part copies, the tax
 * and the amount it was charged on. Every part of a rate taxes the
 * same amount, so the parts of one group carry one base. percent is
 * the part's own, the weight a refund's share is spread by again.
 */
final class TaxShare
{
    public function __construct(
        public readonly int $componentId,
        public readonly int $accountId,
        public readonly Money $amount,
        public readonly Money $base,
        public readonly string $percent = '0.0000',
    ) {
    }
}
