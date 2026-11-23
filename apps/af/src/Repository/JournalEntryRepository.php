<?php
// src/Repository/JournalEntryRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\JournalEntryTable;
use TSSG\Works\Af\Database\Tables\JournalLineTable;
use TSSG\Works\Af\Database\Tables\PostingTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Repository\Traits\NumbersByReference;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Journal entries. The one writer is JournalService::post(), which
 * saves a new entry; update() and every delete throw, so an entry
 * is immutable in code, not by convention (modules/ledger.md 12).
 * The reference column is ERD.md's `reference`, so the sequence is
 * read through NumbersByReference, as every Books document's is.
 *
 * Three of the Journal tab's filters name columns of other tables
 * (an account on the lines, a source type on the postings, the
 * pill's unposted scope), so the paginated reads lift them out of
 * the collection and apply them as prepared subqueries before the
 * builder writes the rest (the InvoiceRepository mould).
 */
final class JournalEntryRepository extends AbstractRepository
{
    use NumbersByReference;

    protected string $table = 'tssg_af_journal_entries';
    protected ?string $modelClass = JournalEntry::class;

    /** The Journal tab's word for an entry with no posting row behind it. */
    public const SOURCE_MANUAL = 'manual';

    /** No draft or deleted_at column: an entry is live from the moment it is written. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- The Journal tab's reads

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $filters = $filters->expand($this->modelClass);
        $sort    = $this->declaredSort($sort);
        $query   = $this->query();

        $this->applyLedgerFilters($query, $filters);

        $query->filters($filters)
              ->sort($sort)
              ->paginate($perPage, $page);

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds($filters->getValue('search'), $sort);
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        $filters = $filters->expand($this->modelClass);
        $query   = $this->query();

        $this->applyLedgerFilters($query, $filters);
        $query->filters($filters);

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds($filters->getValue('search'), null);
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->executeCount($query);
    }

    /**
     * The account, source and unposted filters as subqueries, removed
     * from the collection so the builder never writes them as columns
     * of this table. A source of manual is the kind, since a manual
     * entry has no posting row; unposted lists the entries of every
     * source that still has a posting row claimed and not completed
     * past the walk's interval, which is what the Unposted pill counts.
     */
    private function applyLedgerFilters(QueryBuilder $query, FilterCollection $filters): void
    {
        $lines    = JournalLineTable::tableName();
        $postings = PostingTable::tableName();

        $account = (int) $filters->getValue('account_id', 0);
        $filters->remove('account_id');
        if ($account > 0) {
            $query->wherePrepared('id IN (SELECT entry_id FROM %i WHERE account_id = %d)', $lines, $account);
        }

        $source = (string) $filters->getValue('source_type', '');
        $filters->remove('source_type');
        if ($source === self::SOURCE_MANUAL) {
            $query->filter('kind', JournalEntry::KIND_MANUAL);
        } elseif ($source !== '') {
            $query->wherePrepared(
                'id IN (SELECT journal_id FROM %i WHERE source_type = %s AND journal_id IS NOT NULL)',
                $postings,
                $source
            );
        }

        $unposted = (string) $filters->getValue('unposted', '');
        $filters->remove('unposted');
        if ($unposted === '1') {
            $query->wherePrepared(
                'id IN (SELECT p2.journal_id FROM %i p1
                        INNER JOIN %i p2 ON p2.source_type = p1.source_type AND p2.source_id = p1.source_id
                        WHERE p1.journal_id IS NULL
                          AND p1.posted_at <= DATE_SUB(NOW(), INTERVAL %d SECOND)
                          AND p2.journal_id IS NOT NULL)',
                $postings,
                $postings,
                ReconcileBillingPostings::INTERVAL_SECONDS
            );
        }
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference', 'memo'],
            dateFields: ['entry_date', 'created_at'],
            defaultSortField: 'id',
        );
    }

    // -- Lookups

    public function findByReference(string $reference): ?JournalEntry
    {
        return $this->findOneBy('reference', $reference);
    }

    /** The reversal that cancels an entry, or null while it stands. */
    public function reversalOf(int $entryId): ?JournalEntry
    {
        return $this->findOneBy('reverses_id', $entryId);
    }

    /** The newest entry's id, 0 for an empty journal: entries are never changed or deleted, so it says whether the journal moved. */
    public function latestId(): int
    {
        return (int) $this->db->get_var($this->db->prepare('SELECT COALESCE(MAX(id), 0) FROM %i', $this->table));
    }

    /**
     * The opening entry the wizard's grid posted and nothing has
     * reversed: kind opening with no posting row behind it, which tells
     * it from the walk's per-invoice opening receivables (POSTING.md 6).
     * postOpeningBalances() replaces it by reversal (LEDGER.md 5.4).
     */
    public function findStandingOpening(): ?JournalEntry
    {
        $entries  = JournalEntryTable::tableName();
        $postings = PostingTable::tableName();

        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT e.* FROM %i e
                 LEFT JOIN %i p ON p.journal_id = e.id
                 LEFT JOIN %i r ON r.reverses_id = e.id
                 WHERE e.kind = %s AND p.id IS NULL AND r.id IS NULL
                 ORDER BY e.id DESC
                 LIMIT 1",
                $this->table,
                $postings,
                $entries,
                JournalEntry::KIND_OPENING
            ),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    // -- The page's seeds

    /**
     * The debit total of each entry in one query, keyed by entry id,
     * as decimal strings for the model to wrap in Money.
     *
     * @param  list<int> $ids
     * @return array<int, string>
     */
    public function totalsForEntries(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT entry_id, COALESCE(SUM(debit), 0) AS total
                 FROM %i
                 WHERE entry_id IN ({$placeholders})
                 GROUP BY entry_id",
                JournalLineTable::tableName(),
                ...$ids
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(int) $row['entry_id']] = (string) $row['total'];
        }

        return $out;
    }

    /**
     * The posting row behind each entry in one query, keyed by entry
     * id: source type, source id and the reference the row keeps.
     *
     * @param  list<int> $ids
     * @return array<int, array{source_type: string, source_id: int, reference: string}>
     */
    public function sourcesForEntries(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT journal_id, source_type, source_id, reference
                 FROM %i
                 WHERE journal_id IN ({$placeholders})",
                PostingTable::tableName(),
                ...$ids
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(int) $row['journal_id']] = [
                'source_type' => (string) $row['source_type'],
                'source_id'   => (int) $row['source_id'],
                'reference'   => (string) ($row['reference'] ?? ''),
            ];
        }

        return $out;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A posted journal entry is never changed; post a reversal.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A posted journal entry is never deleted; post a reversal.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A posted journal entry is never deleted; post a reversal.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('A posted journal entry is never deleted; post a reversal.');
    }
}
