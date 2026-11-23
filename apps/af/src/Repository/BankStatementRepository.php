<?php
// src/Repository/BankStatementRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BankStatement;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Bank statements (modules/banking.md 3): one row per import or pull,
 * read newest first for the account page's Statements panel and by
 * period for the reconciliation that covers one. Written once by
 * ImportService::run() and the pull: update() and the soft delete
 * throw, so a statement is kept with its lines whoever asks.
 */
final class BankStatementRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_bank_statements';
    protected ?string $modelClass = BankStatement::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * An account's statements, newest first.
     *
     * @return BankStatement[]
     */
    public function findByAccount(int $accountId, int $limit = 20): array
    {
        return $this->execute(
            $this->query()
                ->filter('bank_account_id', $accountId)
                ->sortBy('created_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /** The one import whose period covers a day, the latest when several do; null when none carried a period that does. */
    public function findCovering(int $accountId, string $date): ?BankStatement
    {
        $rows = $this->execute(
            $this->query()
                ->filter('bank_account_id', $accountId)
                ->wherePrepared('period_start IS NOT NULL AND period_end IS NOT NULL AND period_start <= %s AND period_end >= %s', $date, $date)
                ->sortBy('period_end', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /** The latest statement that carried a period end, for the reconciliation's default date and balance. */
    public function findLatestWithPeriod(int $accountId): ?BankStatement
    {
        $rows = $this->execute(
            $this->query()
                ->filter('bank_account_id', $accountId)
                ->where('period_end IS NOT NULL')
                ->sortBy('period_end', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    // -- The import's one later write

    /** The counts, once the lines are in: part of the import's one write, inside its transaction. */
    public function setCounts(int $id, int $lineCount, int $duplicateCount): void
    {
        $this->db->query(
            $this->db->prepare(
                'UPDATE %i SET line_count = %d, duplicate_count = %d, updated_at = %s WHERE id = %d',
                $this->table,
                $lineCount,
                $duplicateCount,
                current_time('mysql'),
                $id
            )
        );
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A statement is written once; its lines are the record.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A statement is kept with its lines.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A statement is kept with its lines.');
    }
}
