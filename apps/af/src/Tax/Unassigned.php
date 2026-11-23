<?php
// src/Tax/Unassigned.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What reads Not assigned (modules/taxes.md 4): the tax standing on
 * the parent Sales Tax Payable with no part behind it. invoices are
 * the documents Assign can move once a rate explains their
 * percentage, each with its date, percentage, tax, why no rate
 * does and, once one does, the agencies its tax will go to; shares
 * are a refund's or a credit's tax that posted
 * unassigned, which Assign leaves for a journal entry; other is the
 * rest of the parent's own balance, a line a person typed or an
 * opening balance.
 */
final class Unassigned
{
    /**
     * @param list<array{id: int, reference: string, date: string, percent: string, tax: Money, reason: string, ready: bool, to: list<string>}> $invoices
     * @param list<array{label: string, amount: Money, entry_id: int}>                                                          $shares
     */
    public function __construct(
        public readonly Money $amount,
        public readonly array $invoices,
        public readonly array $shares,
        public readonly Money $other,
        public readonly int $accountId,
    ) {
    }

    /** The Not assigned pill's count: the documents behind the amount. */
    public function count(): int
    {
        return count($this->invoices);
    }

    public function invoiceTotal(): Money
    {
        $sum = Money::ofMinor(0, $this->amount->currency());
        foreach ($this->invoices as $invoice) {
            $sum = $sum->plus($invoice['tax']);
        }

        return $sum;
    }

    public function isEmpty(): bool
    {
        return $this->invoices === [] && $this->shares === [] && $this->other->isZero();
    }
}
