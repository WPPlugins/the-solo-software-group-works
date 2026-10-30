<?php
// src/Utils/CalculationUtils.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Shared financial calculations for invoices and proposals.
 *
 * All methods are static and stateless. Currency values are
 * rounded to 2 decimal places. Handles both percentage and
 * flat discount types.
 *
 * computeDocumentTotals() orchestrates the full calculation
 * pipeline for any document (invoice or proposal). Atomic
 * methods remain available for single-use callers.
 */
final class CalculationUtils
{
    /**
     * Compute all document totals in one pass.
     *
     * Orchestrates subtotal, discount, tax, total, and balance
     * from line items and financial config. Used by both
     * InvoiceService and ProposalService so the calculation
     * sequence is defined once.
     *
     * @param array $lineItems         Objects/arrays with 'amount' key
     * @param float $discountAmount    Flat or percentage value
     * @param bool  $discountIsPercent True if discount is a percentage
     * @param float $taxRate           Tax rate as percent (8 = 8%)
     * @param float $amountPaid        Gross payments received (invoices only)
     * @param float $depositApplied    Deposit credits (invoices only)
     * @param float $creditsApplied    Credit notes (invoices only)
     * @param float $amountRefunded    Refunds issued (invoices only)
     * @return array{subtotal: float, discount: float, tax_amount: float, total: float, balance_due: float}
     */
    public static function computeDocumentTotals(
        array $lineItems,
        float $discountAmount = 0.0,
        bool  $discountIsPercent = false,
        float $taxRate = 0.0,
        float $amountPaid = 0.0,
        float $depositApplied = 0.0,
        float $creditsApplied = 0.0,
        float $amountRefunded = 0.0
    ): array {
        $subtotal      = self::computeSubtotal($lineItems);
        $discount      = self::applyDiscount($subtotal, $discountAmount, $discountIsPercent);
        $afterDiscount = max($subtotal - $discount, 0);
        $taxAmount     = self::computeTax($afterDiscount, $taxRate);
        $total         = self::computeTotal($subtotal, $discount, $taxAmount);
        $balanceDue    = self::computeBalance(
            $total,
            $amountPaid,
            $depositApplied,
            $creditsApplied,
            $amountRefunded
        );

        return [
            'subtotal'    => $subtotal,
            'discount'    => $discount,
            'tax_amount'  => $taxAmount,
            'total'       => $total,
            'balance_due' => $balanceDue,
        ];
    }

    /**
     * Sum line item amounts into a subtotal.
     *
     * @param array $lineItems Array of objects/arrays with 'amount' key
     * @return float Rounded subtotal
     */
    public static function computeSubtotal(array $lineItems): float
    {
        $sum = 0.0;

        foreach ($lineItems as $item) {
            $amount = is_object($item)
                ? (float) ($item->amount ?? 0)
                : (float) ($item['amount'] ?? 0);

            $sum += $amount;
        }

        return round($sum, 2);
    }

    /**
     * Compute the effective discount value.
     *
     * @param float $subtotal      Base amount to discount against
     * @param float $discountAmount Flat amount or percentage value
     * @param bool  $isPercent      True if discountAmount is a percentage
     * @return float Discount value (always positive, capped at subtotal)
     */
    public static function applyDiscount(
        float $subtotal,
        float $discountAmount,
        bool $isPercent
    ): float {
        if ($discountAmount <= 0) {
            return 0.0;
        }

        $discount = $isPercent
            ? round($subtotal * ($discountAmount / 100), 2)
            : round($discountAmount, 2);

        // Never discount more than the subtotal
        return min($discount, $subtotal);
    }

    /**
     * Compute tax on the post-discount amount.
     *
     * @param float $afterDiscount Amount after discount applied
     * @param float $rate          Tax rate as percent (8 = 8%)
     * @return float Tax amount
     */
    public static function computeTax(float $afterDiscount, float $ratePercent): float
    {
        if ($ratePercent <= 0 || $afterDiscount <= 0) {
            return 0.0;
        }

        return round($afterDiscount * ($ratePercent / 100), 2);
    }

    /**
     * Compute the total from components.
     *
     * @param float $subtotal Subtotal before adjustments
     * @param float $discount Discount value (positive)
     * @param float $tax      Tax amount
     * @return float Final total (never negative)
     */
    public static function computeTotal(
        float $subtotal,
        float $discount,
        float $tax
    ): float {
        $total = $subtotal - $discount + $tax;
        return round(max($total, 0), 2);
    }

    /**
     * Compute the remaining balance due.
     *
     * Payments are the gross ledger. Refunds add back only when
     * they restored what the client owes, so callers pass the
     * reversal subset (Payment::sumReopeningRefunds), not every
     * refund: a write-off returned money and closed the debt with
     * it, and adding it back would re-bill for the refund.
     *
     * @param float $total          Invoice/proposal total
     * @param float $amountPaid     Gross payments received
     * @param float $depositApplied Deposit credit applied
     * @param float $creditsApplied Credit notes applied
     * @param float $amountRefunded Balance-restoring refunds (positive value)
     * @return float Balance due (never negative)
     */
    public static function computeBalance(
        float $total,
        float $amountPaid = 0.0,
        float $depositApplied = 0.0,
        float $creditsApplied = 0.0,
        float $amountRefunded = 0.0
    ): float {
        $balance = $total - $amountPaid + $amountRefunded - $depositApplied - $creditsApplied;
        return round(max($balance, 0), 2);
    }

    /**
     * Compute amount from quantity and rate.
     *
     * @param float $quantity Item quantity
     * @param float $rate     Per-unit rate
     * @return float Computed amount
     */
    public static function computeLineAmount(float $quantity, float $rate): float
    {
        return round($quantity * $rate, 2);
    }
}
