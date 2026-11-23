<?php
// src/Tax/Figures.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * A filing period's figures as a screen reads them (modules/taxes.md
 * 5): total sales, each part's taxable sales and tax, and the four
 * the return is filed at. netDue is collected less adjustments plus
 * what earlier periods carried forward, and may be negative, a credit
 * the agency owes; a period files at due(), which is that figure or
 * zero. frozen says the figures are the row's, written at filing,
 * rather than the journal's as it stands.
 */
final class Figures
{
    /**
     * @param list<array{component_id: int, name: string, percent: string, taxable: Money, collected: Money, adjustments: Money}> $parts
     */
    public function __construct(
        public readonly Money $totalSales,
        public readonly array $parts,
        public readonly Money $collected,
        public readonly Money $adjustments,
        public readonly Money $carried,
        public readonly bool $frozen,
    ) {
    }

    public function netDue(): Money
    {
        return $this->collected->minus($this->adjustments)->plus($this->carried);
    }

    /** What the period files and pays at: the net due, or zero when it is negative. */
    public function due(): Money
    {
        $net = $this->netDue();

        return $net->isNegative() ? Money::ofMinor(0, $net->currency()) : $net;
    }

    /**
     * What a filing freezes beside the three decimals: total sales
     * and each part's name, percentage, taxable sales, collected and
     * adjustments, every amount a decimal string.
     *
     * @return array{total_sales: string, parts: list<array<string, mixed>>}
     */
    public function breakdown(): array
    {
        $parts = [];
        foreach ($this->parts as $part) {
            $parts[] = [
                'component_id' => $part['component_id'],
                'name'         => $part['name'],
                'percent'      => $part['percent'],
                'taxable'      => $part['taxable']->toDecimal(),
                'collected'    => $part['collected']->toDecimal(),
                'adjustments'  => $part['adjustments']->toDecimal(),
            ];
        }

        return ['total_sales' => $this->totalSales->toDecimal(), 'parts' => $parts];
    }
}
