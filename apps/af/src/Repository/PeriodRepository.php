<?php
// src/Repository/PeriodRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Period;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * The materialised months. PeriodService writes them: ensure() on
 * the first post into a month, the lock columns on a lock move, the
 * closing entry on a close. Nothing deletes a period.
 */
final class PeriodRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_periods';
    protected ?string $modelClass = Period::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    public function findByStart(string $startsOn): ?Period
    {
        return $this->findOneBy('starts_on', $startsOn);
    }

    public function findContaining(string $date): ?Period
    {
        $rows = $this->execute(
            $this->query()
                ->wherePrepared('starts_on <= %s AND ends_on >= %s', $date, $date)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * @return Period[] oldest first
     */
    public function findByFiscalYear(int $fiscalYear): array
    {
        return $this->execute(
            $this->query()
                ->filter('fiscal_year', $fiscalYear)
                ->sortBy('starts_on', 'ASC')
        );
    }

    /**
     * The fiscal years with a materialised month, newest first, for the
     * Periods tab's year selector.
     *
     * @return list<int>
     */
    public function fiscalYears(): array
    {
        $years = $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT fiscal_year FROM %i ORDER BY fiscal_year DESC",
                $this->table
            )
        );

        return array_map('intval', $years ?: []);
    }

    /**
     * Mark every period ending on or before the date locked and clear
     * the ones after it, which is the lock date made visible per month.
     */
    public function applyLockDate(?string $lockDate, ?int $actorId): void
    {
        if ($lockDate === null) {
            $this->executeUpdate(
                $this->query()->where('locked_at IS NOT NULL'),
                ['locked_at' => null, 'locked_by' => null]
            );

            return;
        }

        $this->executeUpdate(
            $this->query()
                ->wherePrepared('ends_on <= %s', $lockDate)
                ->where('locked_at IS NULL'),
            ['locked_at' => current_time('mysql'), 'locked_by' => $actorId]
        );

        $this->executeUpdate(
            $this->query()
                ->wherePrepared('ends_on > %s', $lockDate)
                ->where('locked_at IS NOT NULL'),
            ['locked_at' => null, 'locked_by' => null]
        );
    }

    /** Point a fiscal year's periods at their closing entry, or clear them on a reopen. */
    public function setClosingEntry(int $fiscalYear, ?int $entryId): void
    {
        $this->executeUpdate(
            $this->query()->filter('fiscal_year', $fiscalYear),
            ['closing_entry_id' => $entryId]
        );
    }

    // -- Refused writes

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A period is never deleted.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A period is never deleted.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('A period is never deleted.');
    }
}
