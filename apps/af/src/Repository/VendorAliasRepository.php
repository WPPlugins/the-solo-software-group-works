<?php
// src/Repository/VendorAliasRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\VendorAlias;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Vendor aliases (modules/vendors.md 3). An alias has no draft and no
 * trash, so the view modes are off and the soft delete throws; Remove
 * hard-deletes the row and a re-point updates it whole. The resolver
 * reads every alias and compares normalised strings in code, since
 * the normalisation (case, spacing, store numbers) is not a thing SQL
 * says; the table is small by nature.
 */
final class VendorAliasRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_vendor_aliases';
    protected ?string $modelClass = VendorAlias::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * @return VendorAlias[] by pattern
     */
    public function findByVendor(int $vendorId): array
    {
        return $this->execute(
            $this->query()
                ->filter('vendor_id', $vendorId)
                ->sortBy('pattern', 'ASC')
        );
    }

    /** The one alias a pattern and kind name, whichever vendor holds it. */
    public function findByPattern(string $pattern, string $matchKind): ?VendorAlias
    {
        $rows = $this->execute(
            $this->query()
                ->filter('pattern', $pattern)
                ->filter('match_kind', $matchKind)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Every alias, for the resolver's pass.
     *
     * @return VendorAlias[]
     */
    public function findAllAliases(): array
    {
        return $this->execute($this->query()->sortBy('pattern', 'ASC'));
    }

    /** One more hit, now: what every resolved match records. */
    public function recordHit(int $id): void
    {
        $now = current_time('mysql');

        $this->db->query(
            $this->db->prepare(
                'UPDATE %i SET hit_count = hit_count + 1, last_hit_at = %s, updated_at = %s WHERE id = %d',
                $this->table,
                $now,
                $now,
                $id
            )
        );
    }

    // -- Refused writes

    public function softDelete(int $id): bool
    {
        throw new LedgerException('An alias is removed, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('An alias is removed, never trashed.');
    }
}
