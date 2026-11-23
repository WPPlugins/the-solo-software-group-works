<?php
// src/Tax/TaxGroup.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * The lines of a document taxed together (modules/taxes.md 5): those
 * of one rate, or of one percentage no rate explains. tax is the
 * group's tax and base the amount it was charged on; shares holds one
 * TaxShare per part when a rate was found, and is empty for a group
 * that posts to the parent Sales Tax Payable with no part, which the
 * screens call Not assigned and reason says why.
 */
final class TaxGroup
{
    /**
     * @param list<TaxShare> $shares
     */
    public function __construct(
        public readonly Money $tax,
        public readonly Money $base,
        public readonly array $shares,
        public readonly string $percent,
        public readonly string $reason = '',
        public readonly ?int $rateId = null,
        public readonly string $rateName = '',
    ) {
    }

    public function isAssigned(): bool
    {
        return $this->shares !== [];
    }
}
