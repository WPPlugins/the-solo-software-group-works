<?php
// src/Repository/PostingRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\JournalEntryTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * The postings table of POSTING.md 4. A row is claimed by its
 * (source_type, source_id, revision) key with INSERT ... ON DUPLICATE
 * KEY UPDATE id = id, the shape CalendarEntryRepository::upsertMany()
 * uses, then read under a row lock inside the poster's transaction
 * and completed once by setJournalId(); update() and the deletes
 * throw so no other path moves a row.
 */
final class PostingRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_postings';
    protected ?string $modelClass = Posting::class;

    /** The table has no created_at, which the default sort names; id is the posting order. */
    public function query(): QueryBuilder
    {
        return parent::query()->sortBy('id', 'DESC');
    }

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- The clock

    /**
     * The Unix time of a datetime the database stamped. posted_at is
     * the column's CURRENT_TIMESTAMP default, written in the database
     * session's time zone, which need not be the site's; the database
     * reads the value back in that same zone, so the answer holds
     * across a daylight saving change too (Posting::postedAtLocal()).
     * Null for a value it cannot read.
     */
    public function epochOf(string $datetime): ?int
    {
        $epoch = $this->db->get_var($this->db->prepare('SELECT UNIX_TIMESTAMP(%s)', $datetime));

        return is_numeric($epoch) && (int) $epoch > 0 ? (int) $epoch : null;
    }

    // -- Claiming and completing

    /**
     * Claim the key with journal_id null and return the row's id,
     * whether this call inserted it or an earlier delivery did. The
     * caller reads the row under lockForUpdate() to learn which.
     */
    public function claim(
        string $sourceType,
        int $sourceId,
        string $revision,
        ?string $documentDate,
        ?string $dueDate,
        ?string $reference
    ): int {
        $cells  = ['%s', '%d', '%s', 'NULL'];
        $values = [$sourceType, $sourceId, $revision];

        foreach ([$documentDate, $dueDate, $reference] as $value) {
            if ($value === null || $value === '') {
                $cells[] = 'NULL';
            } else {
                $cells[]  = '%s';
                $values[] = $value;
            }
        }

        $this->db->query(
            $this->db->prepare(
                'INSERT INTO %i (source_type, source_id, revision, journal_id, document_date, due_date, reference)
                 VALUES (' . implode(', ', $cells) . ')
                 ON DUPLICATE KEY UPDATE id = id',
                $this->table,
                ...$values
            )
        );

        $id = $this->db->get_var(
            $this->db->prepare(
                "SELECT id FROM %i WHERE source_type = %s AND source_id = %d AND revision = %s",
                $this->table,
                $sourceType,
                $sourceId,
                $revision
            )
        );

        if (!$id) {
            throw new LedgerException('The posting could not be started.');
        }

        return (int) $id;
    }

    /**
     * The row's id and journal_id under a row lock, so two deliveries
     * of one revision complete it once. Meaningful only inside a
     * transaction.
     *
     * @return array{id: int, journal_id: ?int}|null
     */
    public function lockForUpdate(int $id): ?array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT id, journal_id FROM %i WHERE id = %d FOR UPDATE",
                $this->table,
                $id
            ),
            ARRAY_A
        );

        if (!$row) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'journal_id' => $row['journal_id'] === null ? null : (int) $row['journal_id'],
        ];
    }

    /** The one write after the claim: the entry the revision produced, set once. */
    public function setJournalId(int $id, int $journalId): bool
    {
        $result = $this->db->query(
            $this->db->prepare(
                "UPDATE %i SET journal_id = %d WHERE id = %d AND journal_id IS NULL",
                $this->table,
                $journalId,
                $id
            )
        );

        return $result !== false && (int) $result === 1;
    }

    // -- Lookups

    public function findByKey(string $sourceType, int $sourceId, string $revision): ?Posting
    {
        $rows = $this->execute(
            $this->query()
                ->filter('source_type', $sourceType)
                ->filter('source_id', $sourceId)
                ->filter('revision', $revision)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * The latest completed posting of a source, the one a new revision
     * reverses: the one whose entry posted last. Entries are numbered as
     * they post, and a row is not: a claim whose first attempt failed is
     * completed later under its earlier id, when the document comes back
     * to that state. Read by the row's id, such a posting was taken for
     * an older one, nothing was found live, and the next change posted
     * the document a second time beside it (security pass 5, R1 L3).
     */
    public function latestPosted(string $sourceType, int $sourceId): ?Posting
    {
        $rows = $this->execute(
            $this->query()
                ->filter('source_type', $sourceType)
                ->filter('source_id', $sourceId)
                ->where('journal_id IS NOT NULL')
                ->sortBy('journal_id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Every completed posting of a source, newest first, by the entry
     * each posted (latestPosted()).
     *
     * @return Posting[]
     */
    public function findBySource(string $sourceType, int $sourceId): array
    {
        return $this->execute(
            $this->query()
                ->filter('source_type', $sourceType)
                ->filter('source_id', $sourceId)
                ->where('journal_id IS NOT NULL')
                ->sortBy('journal_id', 'DESC')
        );
    }

    /** The CRM id behind a reference the ledger has posted, from the copy the row keeps. */
    public function sourceIdForReference(string $sourceType, string $reference): ?int
    {
        $id = $this->db->get_var(
            $this->db->prepare(
                "SELECT source_id FROM %i
                 WHERE source_type = %s AND reference = %s
                 ORDER BY id DESC
                 LIMIT 1",
                $this->table,
                $sourceType,
                $reference
            )
        );

        return $id ? (int) $id : null;
    }

    /**
     * The completed rows after an id, in the order they were written,
     * at most $limit: what the upgrade step that names the open legs
     * walks (Upgrade\AfUpgradeSteps::nameOpenLegs()). The order is
     * set here: query() sorts the newest first, and a walk that keeps
     * its place by the last id it read, handed the newest hundred,
     * read them and then the ninety-nine above its cursor and called
     * itself finished, so every older row kept its unnamed legs.
     *
     * @return Posting[]
     */
    public function findAfter(int $afterId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->where('journal_id IS NOT NULL')
                ->wherePrepared('id > %d', max(0, $afterId))
                ->sortBy('id', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * The sources of one type the ledger holds an opening entry for,
     * after an id and oldest first, each once however often its
     * opening was posted again (Upgrade\AfUpgradeSteps::settleOpenings()).
     *
     * @return list<int>
     */
    public function openingSourceIds(string $sourceType, int $afterId, int $limit): array
    {
        $ids = $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT source_id
                 FROM %i
                 WHERE source_type = %s
                   AND revision LIKE %s
                   AND journal_id IS NOT NULL
                   AND source_id > %d
                 ORDER BY source_id ASC
                 LIMIT %d",
                $this->table,
                $sourceType,
                $this->db->esc_like(Posting::OPENING_PREFIX) . '%',
                max(0, $afterId),
                max(1, $limit)
            )
        );

        return array_map('intval', $ids ?: []);
    }

    /**
     * How many sources of these types hold a posting whose entry
     * stands, neither a reversal nor reversed: what the first read of
     * the CRM has posted so far, for the progress line the dashboard
     * shows after Books setup is finished (modules/setup.md 5).
     *
     * @param list<string> $sourceTypes
     */
    public function countPostedSources(array $sourceTypes): int
    {
        $sourceTypes = array_values(array_filter(array_map('strval', $sourceTypes), static fn(string $type): bool => $type !== ''));
        if ($sourceTypes === []) {
            return 0;
        }

        $entries = JournalEntryTable::tableName();

        $count = $this->db->get_var(
            $this->db->prepare(
                'SELECT COUNT(DISTINCT p.source_type, p.source_id)
                 FROM %i p
                 INNER JOIN %i e ON e.id = p.journal_id
                 LEFT JOIN %i rv ON rv.reverses_id = e.id
                 WHERE e.reverses_id IS NULL AND rv.id IS NULL
                   AND p.source_type IN (' . implode(', ', array_fill(0, count($sourceTypes), '%s')) . ')',
                ...array_merge([$this->table, $entries, $entries], $sourceTypes)
            )
        );

        return (int) $count;
    }

    /** The row behind a journal entry, or null for an entry no posting produced. */
    public function findByJournalId(int $journalId): ?Posting
    {
        return $this->findOneBy('journal_id', $journalId);
    }

    /**
     * Rows claimed and never completed, older than the given seconds
     * (every such row when zero), newest first: what the Unposted pill
     * counts, drawn on the Journal tab.
     *
     * @return Posting[]
     */
    public function findUnposted(int $olderThanSeconds = 0): array
    {
        return $this->execute(
            $this->query()
                ->where('journal_id IS NULL')
                ->wherePrepared('posted_at <= DATE_SUB(NOW(), INTERVAL %d SECOND)', max(0, $olderThanSeconds))
                ->wherePrepared(self::NOT_SUPERSEDED, $this->table, $this->table, $this->table, $this->table)
        );
    }

    /**
     * A claim the document has moved past: a later claim of the same
     * source has posted. Its state is no longer the document's, so Post
     * now has nothing to finish for it, and until pass 5 of the security
     * review it stood on Posting issues for good (R1 S2). A document that
     * comes back to the state posts it again under a repeat key.
     */
    private const NOT_SUPERSEDED = 'NOT EXISTS (SELECT 1 FROM %i later WHERE later.source_type = %i.source_type AND later.source_id = %i.source_id AND later.journal_id IS NOT NULL AND later.id > %i.id)';

    /**
     * Rows claimed and never completed, older than the given seconds
     * (every such row when zero): the Unposted count and the walk's
     * interrupted postings (modules/ledger.md 15, question 8).
     */
    public function countUnposted(int $olderThanSeconds = 0): int
    {
        $count = $this->db->get_var(
            $this->db->prepare(
                "SELECT COUNT(*) FROM %i
                 WHERE journal_id IS NULL
                   AND posted_at <= DATE_SUB(NOW(), INTERVAL %d SECOND)
                   AND " . self::NOT_SUPERSEDED,
                $this->table,
                max(0, $olderThanSeconds),
                $this->table,
                $this->table,
                $this->table,
                $this->table
            )
        );

        return (int) $count;
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A posting row is written once; setJournalId() is its one update.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A posting row is never deleted.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A posting row is never deleted.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('A posting row is never deleted.');
    }
}
