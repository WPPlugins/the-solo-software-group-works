<?php
// src/Repository/AccountMappingRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\AccountMapping;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * The accounts of another product's chart, each against what it is
 * in Books (modules/setup.md 3). One row a source and a folded name,
 * which the table's unique index also guarantees. No draft and no
 * trash: a mapping is changed in place.
 */
final class AccountMappingRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_account_mappings';
    protected ?string $modelClass = AccountMapping::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    /** The row a source's account has, by the md5 of its folded name. */
    public function findByKey(string $source, string $key): ?AccountMapping
    {
        $rows = $this->execute(
            $this->query()
                ->filter('source', $source)
                ->filter('external_key', $key)
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof AccountMapping ? $rows[0] : null;
    }

    /**
     * Every row of a source, in the order the file gave them.
     *
     * @return AccountMapping[]
     */
    public function findBySource(string $source): array
    {
        return $this->execute(
            $this->query()
                ->filter('source', $source)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The rows of a source among the keys given, read once: what a
     * card asks for the accounts one file names.
     *
     * @param string[] $keys
     * @return array<string, AccountMapping> key => row
     */
    public function findByKeys(string $source, array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys))));
        if ($keys === []) {
            return [];
        }

        $rows = $this->execute(
            $this->query()
                ->filter('source', $source)
                ->wherePrepared(
                    'external_key IN (' . implode(',', array_fill(0, count($keys), '%s')) . ')',
                    ...$keys
                )
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->external_key] = $row;
        }

        return $out;
    }

    /** How many of a source's accounts are decided: mapped to an account that is there, or skipped. */
    public function countDecided(string $source): int
    {
        return $this->executeCount(
            $this->query()
                ->filter('source', $source)
                ->wherePrepared('(action = %s OR account_id IS NOT NULL)', AccountMapping::ACTION_SKIP)
        );
    }
}
