<?php
// src/Repository/MileageRateRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\MileageRate;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Mileage rates (modules/expenses.md 14): one row per effective date,
 * read newest first. The rate in force on a date is the latest
 * effective_from on or before it, which is how the two rows of a
 * mid-year change apply themselves. No draft and no trash.
 */
final class MileageRateRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_mileage_rates';
    protected ?string $modelClass = MileageRate::class;

    /** Newest effective date first, the Accounting tab's order. */
    public function query(): QueryBuilder
    {
        return parent::query()->sortBy('effective_from', 'DESC');
    }

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /** The row in force on a date, null before the first row. */
    public function findEffectiveOn(string $date): ?MileageRate
    {
        $rows = $this->execute(
            $this->query()
                ->wherePrepared('effective_from <= %s', $date)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    public function findByEffectiveFrom(string $date): ?MileageRate
    {
        return $this->findOneBy('effective_from', $date);
    }

    /**
     * @return MileageRate[] newest effective date first
     */
    public function findAllRates(): array
    {
        return $this->execute($this->query());
    }
}
