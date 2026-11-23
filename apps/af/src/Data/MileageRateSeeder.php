<?php
// src/Data/MileageRateSeeder.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\MileageRate;
use TSSG\Works\Af\Repository\MileageRateRepository;
use TSSG\Works\Utils\Log;

/**
 * Seeds the standard mileage rates on activation and on update
 * (modules/expenses.md 14), the PromoCodeSeeder's mould: one row per
 * entry of MileageRates whose effective_from is not yet in the table,
 * source seed. A row that exists, seeded or a person's, is left as it
 * is, so an edited rate is never overwritten; a trip freezes its rate
 * when it promotes, so a seed changes no saved trip. Idempotent,
 * listed in AfApp::seeders() and run by DatabaseInstaller after the
 * tables.
 */
final class MileageRateSeeder
{
    /**
     * @return int Number of rates created
     */
    public static function seed(): int
    {
        $repo    = new MileageRateRepository();
        $created = 0;

        foreach (MileageRates::all() as $row) {
            if ($repo->findByEffectiveFrom($row['effective_from']) instanceof MileageRate) {
                continue;
            }

            $rate                 = new MileageRate();
            $rate->tax_year       = $row['tax_year'];
            $rate->effective_from = $row['effective_from'];
            $rate->cents_per_mile = $row['cents_per_mile'];
            $rate->source         = MileageRate::SOURCE_SEED;

            if ($rate->save()) {
                $created++;
            }
        }

        if ($created > 0) {
            Log::debug('[MileageRateSeeder] Created ' . $created . ' mileage rates');
        }

        return $created;
    }
}
