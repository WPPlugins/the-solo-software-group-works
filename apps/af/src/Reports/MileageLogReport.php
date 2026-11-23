<?php
// src/Reports/MileageLogReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\MileageRate;
use TSSG\Works\Af\Repository\MileageRateRepository;
use TSSG\Works\Af\Repository\MileageTripRepository;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Mileage Log (modules/reports.md 10): every business trip in a
 * window by its date, with the purpose, the two places, the job, the
 * vehicle, the miles, the rate the trip froze and its amount, then a
 * total for each vehicle and one for the log. It is the record a
 * mileage deduction is kept by, so the notes name the standard rate
 * of each year the window touches. A row opens the trip.
 *
 * On screen the log shows its first lines and says how many there
 * are; the download carries every one.
 */
final class MileageLogReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_mileage_log';
    }

    public static function title(): string
    {
        return 'Mileage Log';
    }

    public static function icon(): string
    {
        return 'trip';
    }

    public static function description(): string
    {
        return 'Every business trip in a period, with its miles and its rate.';
    }

    public static function group(): string
    {
        return self::GROUP_EXPENSES;
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $trips = new MileageTripRepository();
        $zero  = self::zero($request);
        $count = $trips->countBetween($request->from, $request->to);
        $shown = $trips->findBetween($request->from, $request->to, $request->full ? null : self::SCREEN_LINES);

        $jobs = [];
        foreach ($shown as $trip) {
            if ((int) ($trip->job_ref ?? 0) > 0) {
                $jobs[(int) ($trip->client_ref ?? 0)][] = (int) $trip->job_ref;
            }
        }
        $jobNames = ReportNames::jobs($jobs);

        $rows = [];
        foreach ($shown as $trip) {
            $rows[] = new ReportRow('detail', [
                'date'    => (string) $trip->trip_date,
                'purpose' => trim((string) ($trip->purpose ?? '')),
                'from'    => trim((string) ($trip->from_place ?? '')),
                'to'      => trim((string) ($trip->to_place ?? '')) . (!empty($trip->round_trip) ? ' (round trip)' : ''),
                'job'     => $jobNames[(int) ($trip->job_ref ?? 0)] ?? '',
                'vehicle' => trim((string) ($trip->vehicle ?? '')),
                'miles'   => $trip->miles(),
                'rate'    => $trip->rateCents(),
                'amount'  => $trip->amount()->toDecimal(),
            ], $trip->adminEditUrl());
        }

        // The totals are the window's, whatever the screen shows of it.
        $vehicles = $trips->totalsByVehicle($request->from, $request->to);
        $miles    = 0.0;
        $amount   = $zero;
        foreach ($vehicles as $vehicle => $sums) {
            $figure = Money::fromDecimal($sums['amount'], $request->currency);
            $miles += (float) $sums['miles'];
            $amount = $amount->plus($figure);

            if (count($vehicles) > 1) {
                $rows[] = new ReportRow('subtotal', [
                    'date'   => 'Total, ' . ($vehicle !== '' ? $vehicle : 'no vehicle named'),
                    'miles'  => self::milesText((float) $sums['miles']),
                    'amount' => $figure->toDecimal(),
                ]);
            }
        }
        if ($count > 0) {
            $rows[] = new ReportRow('total', ['date' => 'Total', 'miles' => self::milesText($miles), 'amount' => $amount->toDecimal()]);
        }

        $notes = $this->rateNotes($request);
        if ($count > count($shown)) {
            $notes[] = 'Showing the first ' . number_format(count($shown)) . ' of ' . number_format($count) . ' trips. The download carries every trip.';
        }

        return new ReportResult(
            columns: [
                new ReportColumn('date', 'Date', 'date'),
                new ReportColumn('purpose', 'Purpose'),
                new ReportColumn('from', 'From'),
                new ReportColumn('to', 'To'),
                new ReportColumn('job', 'Job'),
                new ReportColumn('vehicle', 'Vehicle'),
                new ReportColumn('miles', 'Miles', 'text', 'right'),
                new ReportColumn('rate', 'Cents a mile', 'text', 'right'),
                new ReportColumn('amount', 'Amount', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['amount' => $amount->toDecimal()],
            notes: $notes,
            figures: [
                ['label' => 'Trips', 'value' => (string) $count, 'type' => 'count', 'tone' => 'grey'],
                ['label' => 'Miles', 'value' => self::milesText($miles), 'type' => 'text', 'tone' => 'teal'],
                ['label' => 'Amount', 'value' => $amount->toDecimal(), 'tone' => 'gold'],
            ],
        );
    }

    /**
     * The standard rate of each year the window touches, as the
     * Accounting tab holds them, the latest change of a year named
     * with its day.
     *
     * @return list<string>
     */
    private function rateNotes(ReportRequest $request): array
    {
        $first = (int) substr($request->from, 0, 4);
        $last  = (int) substr($request->to, 0, 4);
        $notes = [];

        foreach ((new MileageRateRepository())->findAllRates() as $rate) {
            $year = (int) ($rate->tax_year ?? 0);
            if (!$rate instanceof MileageRate || $year < $first || $year > $last) {
                continue;
            }
            $notes[] = 'The standard rate for ' . $year . ' is ' . $rate->centsLabel() . ' from ' . FormatUtils::date((string) $rate->effective_from) . '.';
        }

        $notes   = array_reverse($notes);
        $notes[] = 'A trip keeps the rate of its own day, so a later change of rate moves no trip already logged.';

        return $notes;
    }

    /** '1,204.5': miles to the one decimal the column holds. */
    private static function milesText(float $miles): string
    {
        return number_format($miles, 1);
    }
}
