<?php
// src/Tax/TaxSplit.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * A document's tax as TaxSplitter answers it (modules/taxes.md 5):
 * one TaxShare per part and the rest unassigned, each with its
 * taxable amount. The shares and the rest sum to the tax that was
 * asked about, to the cent.
 */
final class TaxSplit
{
    /** @var list<TaxGroup> */
    public array $groups = [];

    public function __construct(private readonly string $currency)
    {
    }

    public function add(TaxGroup $group): void
    {
        $this->groups[] = $group;
    }

    /** @return list<TaxShare> */
    public function shares(): array
    {
        $shares = [];
        foreach ($this->groups as $group) {
            foreach ($group->shares as $share) {
                $shares[] = $share;
            }
        }

        return $shares;
    }

    /** The groups no rate explains, which post to the parent account. @return list<TaxGroup> */
    public function unassigned(): array
    {
        return array_values(array_filter($this->groups, static fn(TaxGroup $group): bool => !$group->isAssigned()));
    }

    public function unassignedTotal(): Money
    {
        $sum = Money::ofMinor(0, $this->currency);
        foreach ($this->unassigned() as $group) {
            $sum = $sum->plus($group->tax);
        }

        return $sum;
    }

    public function total(): Money
    {
        $sum = Money::ofMinor(0, $this->currency);
        foreach ($this->groups as $group) {
            $sum = $sum->plus($group->tax);
        }

        return $sum;
    }

    public function isFullyAssigned(): bool
    {
        return $this->unassigned() === [];
    }
}
