<?php
// src/Repository/ClientAliasRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\ClientAlias;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * The merged-client map (LEDGER.md 3.2). record() is idempotent on
 * the merged id, which the table's unique index also guarantees;
 * survivingFor() follows a chain of merges to the client that stands.
 * Append-only: update() and the deletes throw.
 */
final class ClientAliasRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_client_alias';
    protected ?string $modelClass = ClientAlias::class;

    /** A merge chain longer than this is read as a loop and stops. */
    private const MAX_HOPS = 20;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Writing

    /** The alias for a merge, the existing row when the merged id is already mapped. */
    public function record(int $mergedClientRef, int $survivingClientRef, string $mergedAt): ClientAlias
    {
        $existing = $this->findOneBy('merged_client_ref', $mergedClientRef);
        if ($existing instanceof ClientAlias) {
            return $existing;
        }

        $alias                       = new ClientAlias();
        $alias->merged_client_ref    = $mergedClientRef;
        $alias->surviving_client_ref = $survivingClientRef;
        $alias->merged_at            = $mergedAt;

        if (!$alias->save()) {
            throw new LedgerException('The client alias could not be written.');
        }

        return $alias;
    }

    // -- Lookups

    /** The client that stands for a reference, itself when it was never merged. */
    public function survivingFor(int $clientRef): int
    {
        $current = $clientRef;
        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $alias = $this->findOneBy('merged_client_ref', $current);
            if (!$alias instanceof ClientAlias) {
                break;
            }
            $current = (int) $alias->surviving_client_ref;
        }

        return $current;
    }

    /**
     * The client ids whose lines read under a survivor, the survivor
     * included.
     *
     * @return list<int>
     */
    public function refsFor(int $survivingClientRef): array
    {
        $refs = [$survivingClientRef];
        foreach ($this->execute($this->query()->filter('surviving_client_ref', $survivingClientRef)) as $alias) {
            $refs[] = (int) $alias->merged_client_ref;
        }

        return $refs;
    }

    /**
     * Every merged client with the client that survives it, each
     * chain followed to its end, read once: what a report folds a
     * movement by client through, so a merged client's lines join
     * the survivor's.
     *
     * @return array<int, int> merged client id => surviving client id
     */
    public function survivors(): array
    {
        $next = [];
        foreach ($this->execute($this->query()) as $alias) {
            $next[(int) $alias->merged_client_ref] = (int) $alias->surviving_client_ref;
        }

        $out = [];
        foreach (array_keys($next) as $merged) {
            $current = $merged;
            for ($hop = 0; $hop < self::MAX_HOPS && isset($next[$current]); $hop++) {
                $current = $next[$current];
            }
            $out[$merged] = $current;
        }

        return $out;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A client alias is never changed.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A client alias is never deleted.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A client alias is never deleted.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('A client alias is never deleted.');
    }
}
