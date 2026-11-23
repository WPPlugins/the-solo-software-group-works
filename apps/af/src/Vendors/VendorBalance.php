<?php
// src/Vendors/VendorBalance.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Vendors;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What VendorService::balance() answers (modules/vendors.md 5): the
 * open bills' balance due, the payments' unapplied remainder, the
 * credits still available, and the net the business owes, never
 * negative. A surplus of payments or credits over the bills reads
 * "Unapplied" on the vendor page rather than a negative balance;
 * surplus() carries it. A staff vendor also carries what its team
 * member is still owed for the expenses they fronted (round C), which
 * counts toward owed as a bill does. Once every document has posted,
 * owed equals the vendor's Accounts Payable dimension.
 */
final class VendorBalance
{
    public function __construct(
        public readonly Money $openBills,
        public readonly Money $unappliedPayments,
        public readonly Money $availableCredits,
        public readonly Money $owed,
        public readonly Money $surplus,
        public readonly Money $fronted,
    ) {
    }

    public static function of(Money $openBills, Money $unappliedPayments, Money $availableCredits, ?Money $fronted = null): self
    {
        $zero    = Money::ofMinor(0, $openBills->currency());
        $fronted = $fronted ?? $zero;
        $net     = $openBills->plus($fronted)->minus($unappliedPayments)->minus($availableCredits);

        return new self(
            $openBills,
            $unappliedPayments,
            $availableCredits,
            $net->isNegative() ? $zero : $net,
            $net->isNegative() ? $net->negate() : $zero,
            $fronted,
        );
    }

    /** Nothing owed and nothing waiting: Record payment reads "Nothing is owed to Home Depot." */
    public function isSettled(): bool
    {
        return $this->owed->isZero() && $this->surplus->isZero();
    }
}
