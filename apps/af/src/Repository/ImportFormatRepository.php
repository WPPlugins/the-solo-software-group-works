<?php
// src/Repository/ImportFormatRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\ImportFormat;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Import formats (modules/banking.md 3): the artifact rows the import
 * reads by account and header signature, the account's own row first
 * and then one with no account, which is how a file names its account.
 * Written once, counted on every use, deleted from the Banking tab
 * through core's hardDelete(); the table has no deleted_at, so the
 * soft delete throws.
 */
final class ImportFormatRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_import_formats';
    protected ?string $modelClass = ImportFormat::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /** The format for an account and a signature, the account's row first and then the one with no account; null for an unseen shape. */
    public function findBySignature(?int $accountId, string $signature): ?ImportFormat
    {
        if ($accountId !== null && $accountId > 0) {
            $rows = $this->execute($this->query()->filter('bank_account_id', $accountId)->filter('signature', $signature)->limit(1));
            if (isset($rows[0])) {
                return $rows[0];
            }
        }

        $rows = $this->execute($this->query()->where('bank_account_id IS NULL')->filter('signature', $signature)->limit(1));

        return $rows[0] ?? null;
    }

    /**
     * Every format with the signature, any account: what Detect from
     * file reads to name an account from a file alone.
     *
     * @return ImportFormat[]
     */
    public function findAllBySignature(string $signature): array
    {
        return $this->execute($this->query()->filter('signature', $signature)->sortBy('use_count', 'DESC'));
    }

    /**
     * Every format, most used first: the Banking tab's table.
     *
     * @return ImportFormat[]
     */
    public function findAllForTab(): array
    {
        return $this->execute($this->query()->sortBy('use_count', 'DESC')->thenBy('id', 'ASC'));
    }

    /** One more use, stamped on the row itself. */
    public function recordUse(int $id): void
    {
        $this->db->query(
            $this->db->prepare(
                'UPDATE %i SET use_count = use_count + 1, updated_at = %s WHERE id = %d',
                $this->table,
                current_time('mysql'),
                $id
            )
        );
    }

    // -- Refused writes

    public function softDelete(int $id): bool
    {
        throw new LedgerException('An import format is deleted from the Banking tab, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('An import format is deleted from the Banking tab, never trashed.');
    }
}
