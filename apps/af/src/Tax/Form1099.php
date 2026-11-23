<?php
// src/Tax/Form1099.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\Form1099Thresholds;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Money;

/**
 * The 1099 list (modules/taxes.md 5): calendar year, cash basis, one
 * total per vendor marked 1099 contractor: every live one, and an
 * archived one that was paid in the year, since the form is owed for
 * what was paid whatever became of the vendor since (the owner's
 * decision of 10 November 2026). A trashed vendor is never listed.
 * What counts is what
 * was paid: the vendor's bill payments not voided, each whole, and
 * the expenses paid at the time, whoever's money paid; a payment by
 * card is the card company's to report and is shown apart, and a
 * method left unset counts. A vendor credit changes nothing, since
 * the form reports what was paid. 1099-NEC only. The threshold is
 * data per year (Data\Form1099Thresholds) with a Works Admin's own
 * figure over it. Books never files; the list is for whoever does.
 */
final class Form1099
{
    /** One JSON value, a year to an amount: a Works Admin's own thresholds, written by TaxSettingsHandler alone. */
    public const THRESHOLD_SETTING = 'af_1099_threshold';

    private string $currency;

    /** @var array<int, array<int, array{paid: Money, card: Money}>> year => vendor id => sums */
    private array $sums = [];

    public function __construct()
    {
        $this->currency = AfSettings::currency();
    }

    /**
     * One row per live vendor marked 1099 contractor, and per archived
     * one paid anything in the year, by card or otherwise: missing
     * information first, then by what was paid.
     *
     * @return list<Form1099Row>
     */
    public function forYear(int $year): array
    {
        $threshold = $this->money($this->threshold($year));
        $sums      = $this->sumsFor($year);
        $zero      = $this->money('0');
        $rows      = [];

        foreach (Vendor::findLive() as $vendor) {
            if (!$vendor->is1099()) {
                continue;
            }

            $paid   = $sums[(int) $vendor->id]['paid'] ?? $zero;
            $rows[] = new Form1099Row(
                $vendor,
                $paid,
                $sums[(int) $vendor->id]['card'] ?? $zero,
                $threshold,
                $paid->compare($threshold) >= 0,
                self::missingFor($vendor)
            );
        }

        foreach ((new VendorRepository())->findArchivedContractors() as $vendor) {
            $paid = $sums[(int) $vendor->id]['paid'] ?? $zero;
            $card = $sums[(int) $vendor->id]['card'] ?? $zero;
            if ($paid->isZero() && $card->isZero()) {
                continue;
            }

            $rows[] = new Form1099Row($vendor, $paid, $card, $threshold, $paid->compare($threshold) >= 0, self::missingFor($vendor), true);
        }

        usort($rows, static function (Form1099Row $a, Form1099Row $b): int {
            return [$b->missing !== [], $b->paid->minor()] <=> [$a->missing !== [], $a->paid->minor()];
        });

        return $rows;
    }

    /**
     * Live vendors paid at or over the threshold in the year without
     * the 1099 flag, the most paid first: each may need one.
     *
     * @return list<Form1099Row>
     */
    public function unmarkedOver(int $year): array
    {
        $threshold = $this->money($this->threshold($year));
        $sums      = $this->sumsFor($year);
        $rows      = [];

        foreach (Vendor::findLive() as $vendor) {
            $paid = $sums[(int) $vendor->id]['paid'] ?? null;
            if ($vendor->is1099() || $paid === null || $paid->compare($threshold) < 0) {
                continue;
            }

            $rows[] = new Form1099Row($vendor, $paid, $sums[(int) $vendor->id]['card'], $threshold, true, self::missingFor($vendor));
        }

        usort($rows, static fn(Form1099Row $a, Form1099Row $b): int => $b->paid->minor() <=> $a->paid->minor());

        return $rows;
    }

    /** The year's threshold as a decimal string: the Works Admin's own figure, else the shipped one. */
    public function threshold(int $year): string
    {
        $own = self::overrides()[$year] ?? null;

        return $own ?? Form1099Thresholds::forYear($year)['amount'];
    }

    /**
     * A Works Admin's own thresholds.
     *
     * @return array<int, string> year => decimal string
     */
    public static function overrides(): array
    {
        $out = [];
        foreach (Settings::json(self::THRESHOLD_SETTING, []) as $year => $amount) {
            if (is_numeric($year) && preg_match('/^\d{1,9}(\.\d{1,2})?$/', (string) $amount)) {
                $out[(int) $year] = Money::fromDecimal((string) $amount, AfSettings::currency())->toDecimal();
            }
        }

        return $out;
    }

    /**
     * The tax year the 1099s tab opens on: last calendar year from 1
     * January to the end of February, when the forms are due, and the
     * current year after.
     */
    public static function defaultYear(?string $today = null): int
    {
        $today ??= current_time('Y-m-d');
        $year    = (int) substr($today, 0, 4);

        return (int) substr($today, 5, 2) <= 2 ? $year - 1 : $year;
    }

    /** What a 1099 still needs from a vendor: the tax id, and an address with street, city, state and ZIP. @return list<string> */
    private static function missingFor(Vendor $vendor): array
    {
        $missing = [];
        // A number that no longer reads is missing as surely as none
        // (Vendor::taxIdDigits()).
        if (!$vendor->taxIdReadable()) {
            $missing[] = Form1099Row::MISSING_TAX_ID;
        }

        foreach (['street', 'city', 'state', 'zip'] as $field) {
            if (trim((string) ($vendor->{$field} ?? '')) === '') {
                $missing[] = Form1099Row::MISSING_ADDRESS;
                break;
            }
        }

        return $missing;
    }

    /**
     * Paid and by card per vendor over the calendar year, payments
     * and expenses together, read once per year.
     *
     * @return array<int, array{paid: Money, card: Money}>
     */
    private function sumsFor(int $year): array
    {
        if (isset($this->sums[$year])) {
            return $this->sums[$year];
        }

        $from = sprintf('%04d-01-01', $year);
        $to   = sprintf('%04d-12-31', $year);
        $out  = [];

        foreach ([
            (new BillPaymentRepository())->sumsByVendorBetween($from, $to),
            (new ExpenseRepository())->sumsByVendorBetween($from, $to),
        ] as $source) {
            foreach ($source as $vendorId => $sums) {
                $out[$vendorId] ??= ['paid' => $this->money('0'), 'card' => $this->money('0')];
                $out[$vendorId]['paid'] = $out[$vendorId]['paid']->plus($this->money($sums['paid']));
                $out[$vendorId]['card'] = $out[$vendorId]['card']->plus($this->money($sums['card']));
            }
        }

        return $this->sums[$year] = $out;
    }

    private function money(string $decimal): Money
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $this->currency);
    }
}
