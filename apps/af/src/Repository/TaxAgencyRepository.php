<?php
// src/Repository/TaxAgencyRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Tax agencies (modules/taxes.md 3). No draft and no trash: the view
 * modes are off, every delete throws, and archived_at is the end.
 * liability_account_id is TaxService's alone to write, through
 * setLiabilityAccount(), so update() refuses a save that moves it.
 */
final class TaxAgencyRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_tax_agencies';
    protected ?string $modelClass = TaxAgency::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(columns: ['name', 'registration']);
    }

    // -- Lookups

    /**
     * @return TaxAgency[] by name
     */
    public function findLive(): array
    {
        return $this->execute($this->query()->where('archived_at IS NULL')->sortBy('name', 'ASC'));
    }

    /**
     * @return TaxAgency[] by name
     */
    public function findArchived(): array
    {
        return $this->execute($this->query()->where('archived_at IS NOT NULL')->sortBy('name', 'ASC'));
    }

    /** The agency holding a name, live or archived: the sub-account is found by it, so a name names one agency. */
    public function findByName(string $name): ?TaxAgency
    {
        $rows = $this->execute($this->query()->filter('name', trim($name))->limit(1));

        return $rows[0] ?? null;
    }

    public function countLive(): int
    {
        return $this->executeCount($this->query()->where('archived_at IS NULL'));
    }

    public function countArchived(): int
    {
        return $this->executeCount($this->query()->where('archived_at IS NOT NULL'));
    }

    // -- The one column a save never moves

    public function setLiabilityAccount(int $id, ?int $accountId): bool
    {
        [$sql, $params] = $this->query()
            ->filter($this->primaryKey, $id)
            ->toUpdateSql(['liability_account_id' => $accountId, 'updated_at' => current_time('mysql')]);

        return $this->db->query($this->db->prepare($sql, $params)) !== false;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        if ($model->isDirtyField('liability_account_id')) {
            throw new LedgerException("An agency's account is set when the agency is created and never moved.");
        }

        return parent::update($model);
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('An agency is archived, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('An agency is archived, never trashed.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('An agency is archived, never deleted.');
    }
}
