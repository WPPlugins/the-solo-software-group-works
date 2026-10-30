<?php
// src/Utils/DiscountUtils.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Discount math shared across invoices, proposals, the
 * BalanceSummary view component, and the DiscountCodeApply
 * widget. Single source of truth for "convert raw discount
 * + flag into actual dollars taken off."
 *
 * Two underlying representations:
 *   percent: discount_amount holds a percentage (0..100)
 *   flat:    discount_amount holds a currency amount
 *
 * Both clamp at the subtotal so a 200% code or a $9999 code
 * on a $50 invoice can never produce a negative total.
 *
 * Stateless. No DB, no settings.
 */
final class DiscountUtils
{
    /**
     * Compute the effective dollar discount for a record.
     *
     * @param float $subtotal    Pre-discount subtotal
     * @param float $rawAmount   discount_amount column value
     * @param bool  $isPercent   discount_is_percent flag
     * @return float  Dollar amount actually taken off
     */
    public static function effective(
        float $subtotal,
        float $rawAmount,
        bool  $isPercent
    ): float {
        if ($rawAmount <= 0 || $subtotal <= 0) {
            return 0.0;
        }

        if ($isPercent) {
            return min(
                round($subtotal * ($rawAmount / 100), 2),
                $subtotal
            );
        }

        return min($rawAmount, $subtotal);
    }
}
