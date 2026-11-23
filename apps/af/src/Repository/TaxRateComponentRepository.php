<?php
// src/Repository/TaxRateComponentRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * The parts of a rate (modules/taxes.md 3). A part a journal line
 * names is history: update() throws when a save moves its percent,
 * agency, first day or account, and hardDelete() throws for the row,
 * so an issued invoice keeps the split it posted with; the name, the
 * order and the last day stay open, which is how a percentage change
 * closes one part and opens the next. A part nothing names yet is
 * corrected or removed freely. No draft and no trash.
 */
final class TaxRateComponentRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_tax_rate_components';
    protected ?string $modelClass = TaxRateComponent::class;

    /** The columns frozen once a journal line names the part. */
    public const FROZEN = ['percent', 'agency_id', 'effective_from', 'liability_account_id'];

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * A rate's parts in their order, each agency's by the day it began.
     *
     * @return TaxRateComponent[]
     */
    public function findByRate(int $rateId): array
    {
        return $this->execute(
            $this->query()
                ->filter('rate_id', $rateId)
                ->sortBy('sort_order', 'ASC')
                ->thenBy('effective_from', 'ASC')
                ->thenBy('id', 'ASC')
        );
    }

    /**
     * @return TaxRateComponent[]
     */
    public function findByAgency(int $agencyId): array
    {
        return $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->sortBy('effective_from', 'ASC')
                ->thenBy('id', 'ASC')
        );
    }

    /**
     * Every part of every rate, read once by the resolver: the tables
     * hold a handful of rows.
     *
     * @return TaxRateComponent[]
     */
    public function findAllParts(): array
    {
        return $this->execute(
            $this->query()
                ->sortBy('rate_id', 'ASC')
                ->thenBy('sort_order', 'ASC')
                ->thenBy('effective_from', 'ASC')
                ->thenBy('id', 'ASC')
        );
    }

    /** The first day any part of an agency applies, or null while it has none: where its periods begin. */
    public function earliestFromForAgency(int $agencyId): ?string
    {
        $date = $this->aggregate($this->query()->filter('agency_id', $agencyId), 'MIN', 'effective_from');

        return $date === null || $date === '' ? null : (string) $date;
    }

    public function nextSortOrder(int $rateId): int
    {
        return (int) $this->aggregate($this->query()->filter('rate_id', $rateId), 'MAX', 'sort_order') + 1;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        foreach (self::FROZEN as $field) {
            if ($model->isDirtyField($field) && $this->isUsed((int) $model->id)) {
                throw new LedgerException('Posted invoices use this percentage, so it never changes. Use Change percentage to start a new one.');
            }
        }

        return parent::update($model);
    }

    public function hardDelete(int $id): bool
    {
        if ($this->isUsed($id)) {
            throw new LedgerException('Posted invoices use this percentage, so it stays. End it instead.');
        }

        return parent::hardDelete($id);
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A part of a rate is ended or removed, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A part of a rate is ended or removed, never trashed.');
    }

    private function isUsed(int $id): bool
    {
        return $id > 0 && (new JournalLineRepository())->countForComponent($id) > 0;
    }
}
