<?php
// src/Data/Form1099Thresholds.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

/**
 * The 1099-NEC reporting threshold by the year the payments were made
 * (modules/taxes.md 5, PAYABLES.md 8), PHP data in the MileageRates
 * manner: the figures as the law stood at the time of writing, which
 * a reader verifies rather than trusts. 600.00 applied to payments
 * made through 2025; the federal law of July 2025 raised it to
 * 2,000.00 for payments made in 2026, indexed for inflation in the
 * years after. A release that follows an IRS notice adds the coming
 * year's row here; a year the data does not hold answers the latest
 * figure, and the 1099s tab says so. A Works Admin's own figure for a
 * year (af_1099_threshold) is read before this one.
 */
final class Form1099Thresholds
{
    /** The threshold for payments made in every year before the first row. */
    private const BEFORE = '600.00';

    /**
     * @return array<int, string> the year payments were made => the threshold, as a decimal string
     */
    public static function all(): array
    {
        return [
            2025 => '600.00',
            // The federal law of July 2025: 2,000.00 for payments made in 2026, indexed afterwards.
            2026 => '2000.00',
        ];
    }

    /**
     * The shipped figure for a year and whether the data holds that
     * year: a later year answers the latest figure with shipped false.
     *
     * @return array{amount: string, shipped: bool}
     */
    public static function forYear(int $year): array
    {
        $all = self::all();
        if (isset($all[$year])) {
            return ['amount' => $all[$year], 'shipped' => true];
        }

        $first = (int) array_key_first($all);
        if ($year < $first) {
            return ['amount' => self::BEFORE, 'shipped' => true];
        }

        return ['amount' => (string) end($all), 'shipped' => false];
    }
}
