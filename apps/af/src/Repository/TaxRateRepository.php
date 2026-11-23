<?php
// src/Repository/TaxRateRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Tax rates (modules/taxes.md 3). ref is written once, at creation,
 * since the CRM stores it on lines and clients: update() throws when
 * a save moves it. The default flag and the cached percent are
 * TaxService's, written through setDefault() and setPercent() so one
 * statement moves the flag off every other row. No draft and no
 * trash: every delete throws, and archived_at is the end.
 */
final class TaxRateRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_tax_rates';
    protected ?string $modelClass = TaxRate::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(columns: ['name', 'ref']);
    }

    // -- Lookups

    /**
     * @return TaxRate[] the default first, then by name
     */
    public function findLive(): array
    {
        return $this->execute(
            $this->query()
                ->where('archived_at IS NULL')
                ->sortBy('is_default', 'DESC')
                ->thenBy('name', 'ASC')
        );
    }

    /**
     * @return TaxRate[] by name
     */
    public function findArchived(): array
    {
        return $this->execute($this->query()->where('archived_at IS NOT NULL')->sortBy('name', 'ASC'));
    }

    /** A rate by the key the CRM stores, live or archived: an issued invoice keeps naming an archived rate. */
    public function findByRef(string $ref): ?TaxRate
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }

        $rows = $this->execute($this->query()->filter('ref', $ref)->limit(1));

        return $rows[0] ?? null;
    }

    public function findLiveByName(string $name): ?TaxRate
    {
        $rows = $this->execute($this->query()->filter('name', trim($name))->where('archived_at IS NULL')->limit(1));

        return $rows[0] ?? null;
    }

    public function findDefault(): ?TaxRate
    {
        $rows = $this->execute($this->query()->filter('is_default', 1)->where('archived_at IS NULL')->limit(1));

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

    /** Every rate ever made, archived ones included: zero means sales tax was never set up here. */
    public function countEver(): int
    {
        return $this->executeCount($this->query());
    }

    // -- The service's writes

    /** One default: the flag leaves every other row in the statement that sets it. */
    public function setDefault(int $id): bool
    {
        $result = $this->db->query(
            $this->db->prepare(
                'UPDATE %i SET is_default = CASE WHEN id = %d THEN 1 ELSE 0 END, updated_at = %s WHERE is_default = 1 OR id = %d',
                $this->table,
                $id,
                current_time('mysql'),
                $id
            )
        );

        return $result !== false;
    }

    public function setPercent(int $id, string $percent): bool
    {
        [$sql, $params] = $this->query()
            ->filter($this->primaryKey, $id)
            ->toUpdateSql(['percent' => $percent]);

        return $this->db->query($this->db->prepare($sql, $params)) !== false;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        if ($model->isDirtyField('ref')) {
            throw new LedgerException("A rate's reference is written once; invoices and clients name the rate by it.");
        }

        return parent::update($model);
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A rate is archived, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A rate is archived, never trashed.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('A rate is archived, never deleted.');
    }
}
