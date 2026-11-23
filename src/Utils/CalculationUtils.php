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
 *
 * Tax is computed per line since per-line tax (CRM_V2.md, section
 * 11): the pass runs on Money, in integer cents, so a line's share
 * of the discount and of the tax is exact and the lines sum to the
 * document's figures to the cent. A document whose lines are all
 * taxable at one rate totals exactly what the one-rate arithmetic
 * gave, which bin/smoke/money.php proves on the same inputs.
 * assets/js/shared/line-tax.js is the browser's copy, for the
 * editor's live totals and the public proposal's.
 */
final class CalculationUtils
{
    /** Money needs a currency to hold cents in; the pass never mixes two, so one stands for any. */
    private const UNIT = 'USD';

    /**
     * Compute all document totals in one pass.
     *
     * Orchestrates subtotal, discount, tax, total, and balance
     * from line items and financial config. Used by both
     * InvoiceService and ProposalService so the calculation
     * sequence is defined once.
     *
     * A line may say whether it is taxable ('taxable') and carry its
     * own rate ('tax_rate', and 'tax_rate_ref' when the rate is a
     * named one); a line that says neither is taxable at $taxRate, as
     * every line was before per-line tax. The answer carries each
     * line's taxable amount and tax under 'lines', keyed as the lines
     * were given.
     *
     * @param array  $lineItems         Objects/arrays with 'amount', and optionally 'taxable', 'tax_rate', 'tax_rate_ref', 'discountable'
     * @param float  $discountAmount    Flat or percentage value
     * @param bool   $discountIsPercent True if discount is a percentage
     * @param float|string $taxRate     The document's rate as percent (8 = 8%), up to four decimals
     * @param float  $amountPaid        Gross payments received (invoices only)
     * @param float  $depositApplied    Deposit credits (invoices only)
     * @param float  $creditsApplied    Credit notes (invoices only)
     * @param float  $amountRefunded    Refunds issued (invoices only)
     * @param float  $carriedForward    Balance a later invoice carries (invoices only)
     * @return array{subtotal: float, discount: float, tax_amount: float, total: float, balance_due: float, lines: array<int|string, array{taxable: bool, tax_rate: string, tax_base: string, tax_amount: string}>}
     */
    public static function computeDocumentTotals(
        array $lineItems,
        float $discountAmount = 0.0,
        bool  $discountIsPercent = false,
        float|string $taxRate = 0.0,
        float $amountPaid = 0.0,
        float $depositApplied = 0.0,
        float $creditsApplied = 0.0,
        float $amountRefunded = 0.0,
        float $carriedForward = 0.0
    ): array {
        $subtotal   = self::computeSubtotal($lineItems);
        $discount   = self::applyDiscount($subtotal, $discountAmount, $discountIsPercent);
        $lines      = self::computeLineTax($lineItems, $discount, $taxRate);
        $taxAmount  = (float) $lines['tax'];
        $total      = self::computeTotal($subtotal, $discount, $taxAmount);
        $balanceDue = self::computeBalance(
            $total,
            $amountPaid,
            $depositApplied,
            $creditsApplied,
            $amountRefunded,
            $carriedForward
        );

        return [
            'subtotal'    => $subtotal,
            'discount'    => $discount,
            'tax_amount'  => $taxAmount,
            'total'       => $total,
            'balance_due' => $balanceDue,
            'lines'       => $lines['lines'],
        ];
    }

    /**
     * The per-line pass (CRM_V2.md, section 11). The discount is
     * shared across the lines with a positive amount in proportion to
     * them by largest remainder; a taxable line's taxable amount is
     * its amount less its share; the taxable lines are grouped by rate
     * (the reference, or the percentage for a line that names none);
     * each group's tax is its taxable total times its percentage,
     * rounded half away from zero once, then shared across its lines
     * in proportion by largest remainder; the document's tax is the
     * sum. A line with a negative amount takes no share of the
     * discount and counts in its group at its own amount, and a group
     * whose taxable total is not above zero is not taxed. Nor does a
     * line that says 'discountable' => false, a balance carried from
     * another invoice: the discount is on what this document sells.
     *
     * @param  array        $lineItems
     * @param  float|string $taxRate   the rate of a taxable line that carries none of its own
     * @return array{tax: string, lines: array<int|string, array{taxable: bool, tax_rate: string, tax_base: string, tax_amount: string}>}
     */
    public static function computeLineTax(array $lineItems, float $discount, float|string $taxRate): array
    {
        $zero        = Money::ofMinor(0, self::UNIT);
        $defaultRate = self::percentString($taxRate);
        $amounts     = [];
        $positive    = [];

        foreach ($lineItems as $key => $item) {
            $amounts[$key] = self::cents(self::lineValue($item, 'amount') ?? 0);
            if ($amounts[$key]->minor() > 0 && self::lineValue($item, 'discountable') !== false) {
                $positive[$key] = $amounts[$key]->minor();
            }
        }

        $discountMoney = self::cents($discount);
        $shares        = ($positive !== [] && $discountMoney->minor() > 0) ? $discountMoney->allocate($positive) : [];

        $lines  = [];
        $groups = [];
        foreach ($lineItems as $key => $item) {
            $taxable = self::lineValue($item, 'taxable');
            $taxable = $taxable === null ? true : (bool) $taxable;
            $ownRate = self::lineValue($item, 'tax_rate');
            $rate    = $ownRate === null ? $defaultRate : self::percentString($ownRate);
            $taxed   = $taxable && $rate !== '0.0000';

            $lines[$key] = [
                'taxable'    => $taxable,
                'tax_rate'   => $taxed ? $rate : '0.0000',
                'tax_base'   => '0.00',
                'tax_amount' => '0.00',
            ];

            if (!$taxed) {
                continue;
            }

            $base = $amounts[$key]->minus($shares[$key] ?? $zero);
            $ref  = trim((string) (self::lineValue($item, 'tax_rate_ref') ?? ''));
            $by   = $ref !== '' ? 'ref:' . $ref : 'pct:' . $rate;

            $groups[$by] ??= ['rate' => $rate, 'total' => $zero, 'bases' => []];
            $groups[$by]['total']       = $groups[$by]['total']->plus($base);
            $groups[$by]['bases'][$key] = $base;
            $lines[$key]['tax_base']    = $base->toDecimal();
        }

        $tax = $zero;
        foreach ($groups as $group) {
            if ($group['total']->minor() <= 0) {
                continue;
            }

            $groupTax = $group['total']->percent($group['rate']);
            $tax      = $tax->plus($groupTax);
            if ($groupTax->isZero()) {
                continue;
            }

            // A line below zero in the group lowered the total; it
            // takes none of the tax, which the lines above zero share.
            $weights = array_map(static fn(Money $base): int => max($base->minor(), 0), $group['bases']);
            foreach ($groupTax->allocate($weights) as $key => $share) {
                $lines[$key]['tax_amount'] = $share->toDecimal();
            }
        }

        return ['tax' => $tax->toDecimal(), 'lines' => $lines];
    }

    /**
     * A percentage as the four-decimal string Money takes: '8.3750'
     * for 8.375, '0.0000' for a blank, a negative or anything that is
     * not a number. A stored rate arrives as that string already and
     * is not put through a float on the way.
     */
    public static function percentString(mixed $percent): string
    {
        $text = trim((string) ($percent ?? ''));
        if (is_float($percent) || !preg_match('/^\d{1,3}(\.\d{1,4})?$/', $text)) {
            $number = (float) $percent;
            $text   = $number > 0 ? number_format($number, 4, '.', '') : '0';
        }

        [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');

        return (int) $whole . '.' . str_pad(substr($decimals, 0, 4), 4, '0');
    }

    /** A float or decimal string as whole cents, the one conversion at the boundary (ARCHITECTURE.md, Money). */
    private static function cents(mixed $amount): Money
    {
        return Money::fromDecimal(number_format((float) $amount, 2, '.', ''), self::UNIT);
    }

    /** A field of a line given as an object or an array; null when the line does not carry it. */
    private static function lineValue(mixed $item, string $field): mixed
    {
        if (is_array($item)) {
            return $item[$field] ?? null;
        }

        return is_object($item) ? ($item->{$field} ?? null) : null;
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
     * A balance a later invoice carries is asked for there, on its
     * Previous Balance line, so it comes off here the way a deposit
     * or a credit does (the CRM's BILLING_WORKFLOW.md, Carry-forward).
     *
     * @param float $total          Invoice/proposal total
     * @param float $amountPaid     Gross payments received
     * @param float $depositApplied Deposit credit applied
     * @param float $creditsApplied Credit notes applied
     * @param float $amountRefunded Balance-restoring refunds (positive value)
     * @param float $carriedForward Balance a later invoice carries
     * @return float Balance due (never negative)
     */
    public static function computeBalance(
        float $total,
        float $amountPaid = 0.0,
        float $depositApplied = 0.0,
        float $creditsApplied = 0.0,
        float $amountRefunded = 0.0,
        float $carriedForward = 0.0
    ): float {
        $balance = $total - $amountPaid + $amountRefunded - $depositApplied - $creditsApplied - $carriedForward;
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
