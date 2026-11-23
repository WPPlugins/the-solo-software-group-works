<?php
// src/Repository/BankMatchRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BankMatch;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Split matches (modules/banking.md 3): a line's rows, written whole
 * by ReviewService on confirm and removed whole on undo, read by line
 * for the proposal cell and by entry for the reconciled check. A row
 * is never edited: update() and the soft delete throw.
 */
final class BankMatchRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_bank_matches';
    protected ?string $modelClass = BankMatch::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * @return BankMatch[]
     */
    public function findByLine(int $lineId): array
    {
        return $this->execute($this->query()->filter('bank_line_id', $lineId)->sortBy('id', 'ASC'));
    }

    /** The rows a line holds, dropped whole on undo. */
    public function deleteForLine(int $lineId): int
    {
        return $this->executeDelete($this->query()->filter('bank_line_id', $lineId));
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A match is written whole and never edited.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A match is dropped with its line\'s undo, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A match is dropped with its line\'s undo, never trashed.');
    }
}
