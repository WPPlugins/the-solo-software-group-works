<?php
// src/Utils/StripeAmount.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * An amount as Stripe counts it, and back.
 *
 * Stripe takes and gives every amount as a whole number of a
 * currency's smallest unit, and the smallest unit is not always a
 * hundredth. For most currencies it is (1,000 for 10.00 USD). For
 * the currencies in WHOLE_UNITS there is nothing smaller than one
 * (500 for 500 JPY), and for those in THOUSANDTHS it is a
 * thousandth, which Stripe wants rounded to the nearest ten (5,120
 * for 5.12 KWD). Stripe's own page, Supported currencies, is the
 * authority for both lists; ISK and UGX are whole-unit currencies
 * Stripe still takes as hundredths, so they are in neither.
 *
 * Every amount sent to Stripe or read from it passes through here:
 * a Checkout Session's unit_amount and amount_total, a refund's
 * amount, a payout's and its fees. Until pass 5 of the security
 * review each of those sites multiplied or divided by 100 whatever
 * the currency, so a 12,000 yen invoice opened a checkout for
 * 1,200,000 yen and was then recorded as 12,000 paid.
 */
final class StripeAmount
{
    /** Currencies Stripe counts in whole units. */
    private const WHOLE_UNITS = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
        'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    /** Currencies Stripe counts in thousandths, to the nearest ten. */
    private const THOUSANDTHS = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    /** A document's amount as the integer Stripe is sent. */
    public static function toStripe(float $amount, string $currency): int
    {
        return match (self::unit($currency)) {
            1       => (int) round($amount),
            1000    => (int) round($amount * 100) * 10,
            default => (int) round($amount * 100),
        };
    }

    /** An integer Stripe answered, as a document's amount to two decimals. */
    public static function fromStripe(int $units, string $currency): float
    {
        return round($units / self::unit($currency), 2);
    }

    /**
     * An integer Stripe answered, in the hundredths Money holds for
     * every currency (Money::ofMinor()).
     */
    public static function toHundredths(int $units, string $currency): int
    {
        return (int) round($units * 100 / self::unit($currency));
    }

    /** How many of Stripe's units make one of the currency. */
    private static function unit(string $currency): int
    {
        $code = strtoupper(trim($currency));

        if (in_array($code, self::WHOLE_UNITS, true)) {
            return 1;
        }

        return in_array($code, self::THOUSANDTHS, true) ? 1000 : 100;
    }
}
