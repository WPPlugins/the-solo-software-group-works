<?php
// src/Repository/ReconciliationRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Reconciliation;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Reconciliations (modules/banking.md 3 and 5): an account's closed
 * statements newest first for its page, and the standing one through
 * a date for the reopen rule. The row is frozen once written: update()
 * throws, and the one later write, a Works Manager's reopen, goes
 * through markReopened(), which stamps reopened_at and reopened_by
 * once. Never trashed.
 */
final class ReconciliationRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_reconciliations';
    protected ?string $modelClass = Reconciliation::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * An account's reconciliations, the latest period first, reopened
     * ones included and marked.
     *
     * @return Reconciliation[]
     */
    public function findByAccount(int $accountId, int $limit = 20): array
    {
        return $this->execute(
            $this->query()
                ->filter('bank_account_id', $accountId)
                ->sortBy('period_end', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * The standing reconciliations of every account, the latest
     * period first: what the Reconciliation report offers to print
     * (modules/reports.md 10). A reopened one is its row's end and
     * is not offered.
     *
     * @return Reconciliation[]
     */
    public function findStanding(int $limit = 100): array
    {
        return $this->execute(
            $this->query()
                ->where('reopened_at IS NULL')
                ->sortBy('period_end', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /** The latest standing reconciliation of an account, or null while none stands. */
    public function findLatestStanding(int $accountId): ?Reconciliation
    {
        $rows = $this->execute(
            $this->query()
                ->filter('bank_account_id', $accountId)
                ->where('reopened_at IS NULL')
                ->sortBy('period_end', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    // -- The one later write

    /** The reopen, stamped once; false when the row was already reopened. */
    public function markReopened(int $id, ?int $userId): bool
    {
        $result = $this->db->query(
            $this->db->prepare(
                'UPDATE %i SET reopened_at = %s, reopened_by = %d WHERE id = %d AND reopened_at IS NULL',
                $this->table,
                current_time('mysql'),
                (int) $userId,
                $id
            )
        );

        return $result !== false && $result > 0;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A reconciliation is frozen once written; reopen it instead.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A reconciliation is reopened, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A reconciliation is reopened, never trashed.');
    }
}
