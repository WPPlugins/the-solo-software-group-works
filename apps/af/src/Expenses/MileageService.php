<?php
// src/Expenses/MileageService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the year with no rate, or the trip and the invoice or
// lock date that holds it, and is thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\MileageRate;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * The standard rate and the trips that take it (modules/expenses.md 5).
 * rateFor() is the row with the latest effective_from on or before a
 * date, refused by sentence before the first row; freeze() writes the
 * rate and miles times the rate, half away from zero and with no
 * float on the way, onto a trip at promotion and when its date or
 * miles change, so a later rate edit never moves a saved trip;
 * saveRate() is the Accounting tab's table, a person's row never
 * overwritten by a seed. The model calls the hooks, which hand a
 * promoted trip to DocumentPoster as the expense's do.
 */
final class MileageService
{
    private DocumentPoster $poster;

    /** The person's last vehicle, which a new trip starts with (modules/expenses.md 4). */
    public const LAST_VEHICLE = 'af_last_vehicle';

    public function __construct(?DocumentPoster $poster = null)
    {
        $this->poster = $poster ?? new DocumentPoster();
    }

    // -- The rate

    /** The row in force on a date; "No mileage rate is set for 2024. Add one on the Accounting settings tab." before the first row. */
    public function rateFor(string $date): MileageRate
    {
        $rate = JournalService::isDate($date) ? MileageRate::findEffectiveOn($date) : null;
        if (!$rate instanceof MileageRate) {
            throw new LedgerException('No mileage rate is set for ' . substr($date, 0, 4) . '. Add one on the Accounting settings tab.');
        }

        return $rate;
    }

    /** rate_cents and amount from the rate in force on the trip's date: miles times the rate, half away from zero. */
    public function freeze(MileageTrip $trip): void
    {
        $rate   = $this->rateFor((string) $trip->trip_date);
        $amount = Money::fromDecimal($trip->miles(), $trip->currency())->times($rate->dollarsFactor());

        $trip->rate_cents = $rate->centsPerMile();
        $trip->amount     = $amount->toDecimal();
    }

    /**
     * The Accounting tab's Add a rate: a new row, or the row that
     * already carries the effective date rewritten as the person's;
     * logged with the year, the date and the cents.
     */
    public function saveRate(int $taxYear, string $effectiveFrom, string $centsPerMile, int $actorId): MileageRate
    {
        if ($taxYear < 2000 || $taxYear > 2100) {
            throw new LedgerException('Enter the tax year as four digits.');
        }
        if (!JournalService::isDate($effectiveFrom)) {
            throw new LedgerException('Enter the date the rate applies from as a calendar date.');
        }

        $cents = str_replace([',', ' '], '', trim($centsPerMile));
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $cents)) {
            throw new LedgerException('Enter the rate in cents a mile, like 70.00.');
        }

        $rate = MileageRate::repo()?->findByEffectiveFrom($effectiveFrom) ?? new MileageRate();

        $rate->tax_year       = $taxYear;
        $rate->effective_from = $effectiveFrom;
        $rate->cents_per_mile = Money::fromDecimal($cents, 'USD')->toDecimal();
        $rate->source         = MileageRate::SOURCE_USER;

        if (!$rate->save()) {
            throw new LedgerException('The rate could not be saved.');
        }

        ExpenseActivityLog::recordFor(
            $rate,
            ExpenseActivityLog::ACTION_RATE_CHANGED,
            'Mileage rate for ' . $taxYear . ' from ' . $effectiveFrom . ': ' . $rate->centsLabel(),
            ['tax_year' => $taxYear, 'effective_from' => $effectiveFrom, 'cents_per_mile' => $rate->centsPerMile()],
            $actorId
        );

        return $rate;
    }

    // -- The model's hooks

    public function afterSave(MileageTrip $trip): void
    {
        $this->rememberVehicle($trip);

        if (!$trip->isPostable()) {
            return;
        }

        $this->poster->post($trip);
    }

    /** The vehicle the person named, kept for their next trip; a save that leaves it unchanged writes nothing. */
    private function rememberVehicle(MileageTrip $trip): void
    {
        $vehicle = trim((string) ($trip->vehicle ?? ''));
        $userId  = get_current_user_id();

        if ($vehicle === '' || $userId <= 0 || trim((string) UserSettings::get(self::LAST_VEHICLE, '', $userId)) === $vehicle) {
            return;
        }

        UserSettings::set(self::LAST_VEHICLE, $vehicle, $userId);
    }

    public function afterTrash(MileageTrip $trip): void
    {
        $this->poster->void($trip);
    }

    public function afterRestore(MileageTrip $trip): void
    {
        $this->poster->post($trip);
    }

    // -- The handlers' actions

    public function discard(MileageTrip $trip, int $actorId): void
    {
        if (!$trip->isDraft()) {
            throw new LedgerException('Only an unlogged trip is discarded; a saved one is trashed.');
        }

        if (!$trip->forceDelete()) {
            throw new LedgerException('The trip could not be discarded.');
        }

        Log::debug('[af] trip draft ' . $trip->id . ' discarded by ' . $actorId);
    }

    public function trash(MileageTrip $trip, int $actorId): void
    {
        $refusal = $trip->deleteRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if (!$trip->delete()) {
            throw new LedgerException('The trip could not be trashed.');
        }

        Log::debug('[af] trip ' . $trip->referenceLabel() . ' trashed by ' . $actorId);
    }

    public function restore(MileageTrip $trip, int $actorId): void
    {
        $refusal = $trip->lockRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if (!$trip->restore()) {
            throw new LedgerException('The trip could not be restored.');
        }

        Log::debug('[af] trip ' . $trip->referenceLabel() . ' restored by ' . $actorId);
    }
}
