<?php
// src/Data/MileageRates.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

/**
 * The standard mileage rates MileageRateSeeder inserts
 * (modules/expenses.md 14), PHP data in the StockMessages manner: the
 * figures the IRS published at the time of writing, which a reader
 * verifies rather than trusts. Each release that follows an IRS notice
 * adds the coming year's row here; the seeder inserts a row whose
 * effective date is not yet present and never touches one a person
 * entered or edited.
 */
final class MileageRates
{
    /**
     * @return list<array{tax_year: int, effective_from: string, cents_per_mile: string}>
     */
    public static function all(): array
    {
        return [
            ['tax_year' => 2025, 'effective_from' => '2025-01-01', 'cents_per_mile' => '70.00'],
            // Notice 2026-10.
            ['tax_year' => 2026, 'effective_from' => '2026-01-01', 'cents_per_mile' => '72.50'],
            // Announcement 2026-11, the mid-year increase.
            ['tax_year' => 2026, 'effective_from' => '2026-07-01', 'cents_per_mile' => '76.00'],
        ];
    }
}
