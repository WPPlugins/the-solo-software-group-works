<?php
// src/Model/MileageRate.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\MileageRateRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * The standard mileage rate by tax year, in cents a mile
 * (modules/expenses.md 14): seeded with the published figure by
 * MileageRateSeeder and editable on the Accounting tab. A mid-year
 * change is a second row with its own effective_from; a trip takes
 * the row with the latest effective_from on or before its date and
 * freezes it, so a later edit here never moves a saved trip. A row a
 * person entered carries source user and no seed overwrites it.
 */
class MileageRate extends AbstractModel
{
    public const SOURCE_SEED = 'seed';
    public const SOURCE_USER = 'user';

    public const SOURCE_LABELS = [
        self::SOURCE_SEED => 'Published',
        self::SOURCE_USER => 'You',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'tax_year'       => 'count',
            'effective_from' => 'date',
            'cents_per_mile' => 'money',
            'source'         => 'plaintext',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'source' => ['in' => fn() => array_keys(self::SOURCE_LABELS)],
        ];
    }

    /** The Accounting tab's table writes through MileageHandler::saveRate(), never the generic autosave. */
    protected function editableFields(): array
    {
        return [];
    }

    // -- The rate

    /** '76.00': cents a mile with two decimals, as stored. */
    public function centsPerMile(): string
    {
        $cents = trim((string) ($this->cents_per_mile ?? ''));
        if ($cents === '' || !preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $cents, $m)) {
            return '0.00';
        }

        return $m[1] . '.' . str_pad($m[2] ?? '', 2, '0');
    }

    /**
     * The rate in dollars with four decimals, '0.7600', the factor
     * Money::times() takes so miles times the rate rounds once, half
     * away from zero, with no float on the way.
     */
    public function dollarsFactor(): string
    {
        $digits = str_replace('.', '', $this->centsPerMile());
        $digits = str_pad($digits, 5, '0', STR_PAD_LEFT);

        return substr($digits, 0, -4) . '.' . substr($digits, -4);
    }

    /** '76.0¢ a mile': the trip editor's words (modules/expenses.md 4). */
    public function centsLabel(): string
    {
        $cents = $this->centsPerMile();
        $trim  = substr($cents, -1) === '0' ? substr($cents, 0, -1) : $cents;

        return $trim . '¢ a mile';
    }

    public function sourceLabel(): string
    {
        return self::SOURCE_LABELS[(string) ($this->source ?? '')] ?? '';
    }

    public function isSeeded(): bool
    {
        return $this->source === self::SOURCE_SEED;
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Model wrappers (cached repo access)

    /** The row in force on a date: the latest effective_from on or before it, null before the first row. */
    public static function findEffectiveOn(string $date): ?MileageRate
    {
        return static::repo()?->findEffectiveOn($date);
    }

    /**
     * @return MileageRate[] newest effective date first
     */
    public static function findAllRates(): array
    {
        return static::repo()?->findAllRates() ?? [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MileageRateRepository::class;
    }

    /**
     * A rate is the price of the trips dated under it, so it stays; a new rate starts on its own day.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A mileage rate prices the trips dated under it, so it stays. Add the new rate instead.';
    }
}
