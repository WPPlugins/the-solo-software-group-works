<?php
// src/Handlers/MileageHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Expenses\MileageService;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\MileageRate;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * Trips and the rate (modules/expenses.md 6), at the field tier so a
 * Servicer logs their own: Discard on an unlogged draft the person may
 * act on (RowScoped), the rate for a date with the amount for a figure
 * of miles, which the editor reads under Miles, and the Accounting
 * tab's Add a rate, a Works Admin's, raised to the admin tier by the
 * dispatched action.
 */
final class MileageHandler extends AbstractAjaxHandler
{
    private const ADMIN_ACTIONS = ['tssg_af_mileage_rate_save'];

    protected static function nonceAction(): string
    {
        return 'tssg_af_mileage';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_trip_discard'      => 'discard',
            'tssg_af_mileage_rate'      => 'rate',
            'tssg_af_mileage_rate_save' => 'saveRate',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::ADMIN_ACTIONS, true)
            ? Access::CAP_ADMIN
            : Access::capabilityForHandler(static::class);
    }

    /** POST: trip_id. A draft the person may act on goes for good. */
    public static function discard(): array
    {
        $trip = self::requireModel(MileageTrip::class, 'trip_id');

        if (!Access::canActOn($trip, 'manage')) {
            throw new AjaxException('You do not have permission to do that.', 403);
        }

        try {
            (new MileageService())->discard($trip, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Trip discarded.', 'url' => admin_url('admin.php?page=tssg-expenses-list&tab=mileage')];
    }

    /**
     * POST: date (Y-m-d), miles. The rate in force on the date and, with
     * miles above zero, the miles and the amount: "42.0 miles at 76.0¢
     * a mile on Oct 3, 2026: $31.92".
     */
    public static function rate(): array
    {
        $date  = trim(self::requireString('date'));
        $miles = str_replace([',', ' '], '', trim(self::optionalString('miles')));

        if (!JournalService::isDate($date)) {
            throw new AjaxException('Enter the date as a calendar date.');
        }

        try {
            $rate = (new MileageService())->rateFor($date);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $currency = AfSettings::currency();
        $amount   = null;
        if ($miles !== '' && preg_match('/^\d{1,7}(\.\d)?$/', $miles) && !Money::fromDecimal($miles, $currency)->isZero()) {
            $amount = Money::fromDecimal($miles, $currency)->times($rate->dollarsFactor());
        }

        $label = $rate->centsLabel() . ' on ' . FormatUtils::date($date);

        return [
            'cents'        => $rate->centsPerMile(),
            'cents_label'  => $rate->centsLabel(),
            'amount'       => $amount?->toDecimal(),
            'amount_label' => $amount === null ? '' : FormatUtils::currency($amount->toDecimal(), $currency),
            'label'        => $amount === null
                ? $label
                : number_format((float) $miles, 1, '.', '') . ' miles at ' . $label . ': ' . FormatUtils::currency($amount->toDecimal(), $currency),
        ];
    }

    /** POST: tax_year, effective_from (Y-m-d), cents_per_mile. A Works Admin's; a person's row is never overwritten by a seed. */
    public static function saveRate(): array
    {
        $year  = self::requireInt('tax_year');
        $from  = trim(self::requireString('effective_from'));
        $cents = trim(self::requireString('cents_per_mile'));

        try {
            $rate = (new MileageService())->saveRate($year, $from, $cents, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message'        => 'Rate saved.',
            'id'             => (int) $rate->id,
            'tax_year'       => (int) $rate->tax_year,
            'effective_from' => (string) $rate->effective_from,
            'from_label'     => FormatUtils::date((string) $rate->effective_from),
            'cents_per_mile' => $rate->centsPerMile(),
            'cents_label'    => $rate->centsLabel(),
            'source_label'   => $rate->sourceLabel(),
            'rates'          => array_map(static fn(MileageRate $row): array => [
                'id'             => (int) $row->id,
                'tax_year'       => (int) $row->tax_year,
                'effective_from' => (string) $row->effective_from,
                'from_label'     => FormatUtils::date((string) $row->effective_from),
                'cents_per_mile' => $row->centsPerMile(),
                'cents_label'    => $row->centsLabel(),
                'source_label'   => $row->sourceLabel(),
            ], MileageRate::findAllRates()),
        ];
    }
}
