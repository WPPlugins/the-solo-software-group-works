<?php
// src/Repository/JournalLineRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Database\Tables\AccountTable;
use TSSG\Works\Af\Database\Tables\JournalEntryTable;
use TSSG\Works\Af\Database\Tables\PostingTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\JournalLine;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * Journal lines, written with their entry by JournalService::post()
 * and never changed: update() and every delete throw. The sums here
 * are what the balance check, the year-end close and the balances
 * read; every amount leaves as a decimal string for the caller to
 * wrap in Money. One write follows a line after it is posted,
 * nameDocument(): a document, a job or an item into a column that is
 * empty, never an account, a side or an amount.
 */
final class JournalLineRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_journal_lines';
    protected ?string $modelClass = JournalLine::class;

    /** The table has no created_at, which the default sort names, so every query sorts by id. */
    public function query(): QueryBuilder
    {
        return parent::query()->sortBy('id', 'ASC');
    }

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Lookups

    /**
     * @return JournalLine[] in the order they were written
     */
    public function findByEntry(int $entryId): array
    {
        return $this->execute($this->query()->filter('entry_id', $entryId));
    }

    /**
     * The debit and credit totals of one entry.
     *
     * @return array{debit: string, credit: string}
     */
    public function sumsForEntry(int $entryId): array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COALESCE(SUM(debit), 0) AS debit, COALESCE(SUM(credit), 0) AS credit
                 FROM %i
                 WHERE entry_id = %d",
                $this->table,
                $entryId
            ),
            ARRAY_A
        );

        return [
            'debit'  => (string) ($row['debit'] ?? '0'),
            'credit' => (string) ($row['credit'] ?? '0'),
        ];
    }

    /**
     * Debit and credit totals per account over the entries dated in a
     * window, both ends inclusive, for the accounts of the given types
     * (every type when the list is empty). The year-end close reads
     * the profit and loss types; the balances read everything.
     *
     * @param  list<string> $types
     * @return array<int, array{debit: string, credit: string}> keyed by account id
     */
    public function balancesByAccount(string $from, string $to, array $types = []): array
    {
        $entries  = JournalEntryTable::tableName();
        $accounts = AccountTable::tableName();
        $params   = [$this->table, $entries, $accounts, $from, $to];
        $typeSql  = '';

        if ($types !== []) {
            $typeSql = ' AND a.type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')';
            $params  = array_merge($params, array_values($types));
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 WHERE e.entry_date BETWEEN %s AND %s" . $typeSql . "
                 GROUP BY l.account_id",
                ...$params
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(int) $row['account_id']] = [
                'debit'  => (string) $row['debit'],
                'credit' => (string) $row['credit'],
            ];
        }

        return $out;
    }

    public function countForAccount(int $accountId): int
    {
        return $this->executeCount($this->query()->filter('account_id', $accountId));
    }

    /**
     * balancesByAccount() with every year-end close left out, the
     * closing entries and the reversals a reopen posted for them, so
     * a closed year reads the figures the close moved rather than the
     * zeros it left: what the Schedule C lines and a filing period's
     * total sales are read from (modules/taxes.md 5).
     *
     * @param  list<string> $types
     * @return array<int, array{debit: string, credit: string}> keyed by account id
     */
    public function movementByAccount(string $from, string $to, array $types = []): array
    {
        $entries  = JournalEntryTable::tableName();
        $accounts = AccountTable::tableName();
        $params   = [$this->table, $entries, $accounts, $entries, $from, $to, JournalEntry::KIND_CLOSING, JournalEntry::KIND_CLOSING];
        $typeSql  = '';

        if ($types !== []) {
            $typeSql = ' AND a.type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')';
            $params  = array_merge($params, array_values($types));
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 LEFT JOIN %i r ON r.id = e.reverses_id
                 WHERE e.entry_date BETWEEN %s AND %s
                   AND e.kind <> %s
                   AND (r.id IS NULL OR r.kind <> %s)" . $typeSql . "
                 GROUP BY l.account_id",
                ...$params
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(int) $row['account_id']] = [
                'debit'  => (string) $row['debit'],
                'credit' => (string) $row['credit'],
            ];
        }

        return $out;
    }

    // -- Tax parts

    /** The lines naming a part of a rate: above zero, the part is history (TaxRateComponentRepository). */
    public function countForComponent(int $componentId): int
    {
        return $this->executeCount($this->query()->filter('tax_component_id', $componentId));
    }

    /**
     * The latest entry naming a part, with the document it posted for:
     * a new percentage starts after it (modules/taxes.md 4, the Change
     * percentage modal). Null while nothing names the part.
     *
     * @return array{date: string, reference: string}|null
     */
    public function lastUseOfComponent(int $componentId): ?array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT e.entry_date, e.reference AS entry_reference,
                        (SELECT p.reference FROM %i p WHERE p.journal_id = e.id ORDER BY p.id DESC LIMIT 1) AS document_reference
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 WHERE l.tax_component_id = %d
                 ORDER BY e.entry_date DESC, e.id DESC
                 LIMIT 1",
                PostingTable::tableName(),
                $this->table,
                JournalEntryTable::tableName(),
                $componentId
            ),
            ARRAY_A
        );

        if (!$row) {
            return null;
        }

        $reference = trim((string) ($row['document_reference'] ?? ''));

        return [
            'date'      => (string) $row['entry_date'],
            'reference' => $reference !== '' ? $reference : (string) $row['entry_reference'],
        ];
    }

    // -- The one later write

    /**
     * A document's name into a posted line that has none, and a job
     * or an item into a line that carries none (modules/reports.md
     * 14): the one write a posted line ever takes, and only into a
     * column that is empty, so running it twice changes nothing and
     * no figure can move. Answers how many columns it wrote.
     */
    public function nameDocument(int $lineId, ?string $docType, ?int $docId, ?int $jobRef = null, ?int $itemRef = null): int
    {
        $written = 0;

        if ($docType !== null && $docType !== '' && $docId !== null && $docId > 0) {
            $written += (int) $this->db->query(
                $this->db->prepare(
                    'UPDATE %i SET doc_type = %s, doc_id = %d WHERE id = %d AND doc_type IS NULL AND doc_id IS NULL',
                    $this->table,
                    $docType,
                    $docId,
                    $lineId
                )
            );
        }
        if ($jobRef !== null && $jobRef > 0) {
            $written += (int) $this->db->query(
                $this->db->prepare('UPDATE %i SET job_ref = %d WHERE id = %d AND job_ref IS NULL', $this->table, $jobRef, $lineId)
            );
        }
        if ($itemRef !== null && $itemRef > 0) {
            $written += (int) $this->db->query(
                $this->db->prepare('UPDATE %i SET item_ref = %d WHERE id = %d AND item_ref IS NULL', $this->table, $itemRef, $lineId)
            );
        }

        return $written;
    }

    /**
     * The standing entries that hold a line on an account naming no
     * document, whose description mentions a reference: where a leg
     * waits for the document that reference names to post
     * (LegNamer::waitingOn()). A reversal and the entry it reverses
     * are left out, since the pair sums to nothing either way.
     *
     * @return list<int> entry ids, oldest first
     */
    public function entriesWaitingOn(int $accountId, string $reference, int $limit = 50): array
    {
        $entries = JournalEntryTable::tableName();

        $ids = $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT l.entry_id
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i r ON r.reverses_id = e.id
                 WHERE l.account_id = %d
                   AND l.doc_id IS NULL
                   AND l.description LIKE %s
                   AND e.reverses_id IS NULL
                   AND r.id IS NULL
                 ORDER BY l.entry_id ASC
                 LIMIT %d",
                $this->table,
                $entries,
                $entries,
                $accountId,
                '%' . $this->db->esc_like($reference) . '%',
                max(1, $limit)
            )
        );

        return array_map('intval', $ids ?: []);
    }

    /**
     * What an account holds for one document: every line that names
     * it, debits less credits, as a decimal string, with one entry's
     * lines left out when $exceptEntryId names it. A reversed entry
     * and its reversal are both in the sum and cancel there, since a
     * reversal names what its entry named.
     */
    public function documentNet(int $accountId, string $docType, int $docId, int $exceptEntryId = 0): string
    {
        $net = $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
                 FROM %i
                 WHERE doc_type = %s AND doc_id = %d AND account_id = %d AND entry_id <> %d",
                $this->table,
                $docType,
                $docId,
                $accountId,
                max(0, $exceptEntryId)
            )
        );

        return $net === null ? '0.00' : (string) $net;
    }

    /**
     * The documents of one type an account's lines name that have no
     * completed posting row of their own, after an id and oldest
     * first: an invoice dated before the Books start date that was
     * paid by the time the ledger first walked holds a payment's leg
     * and no entry of its own (Upgrade\AfUpgradeSteps::settleOpenings()).
     *
     * @return list<int>
     */
    public function documentsWithoutPosting(int $accountId, string $docType, int $afterId, int $limit): array
    {
        $ids = $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT l.doc_id
                 FROM %i l
                 LEFT JOIN %i p ON p.source_type = l.doc_type AND p.source_id = l.doc_id AND p.journal_id IS NOT NULL
                 WHERE l.account_id = %d
                   AND l.doc_type = %s
                   AND l.doc_id > %d
                   AND p.id IS NULL
                 ORDER BY l.doc_id ASC
                 LIMIT %d",
                $this->table,
                PostingTable::tableName(),
                $accountId,
                $docType,
                max(0, $afterId),
                max(1, $limit)
            )
        );

        return array_map('intval', $ids ?: []);
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        throw new LedgerException('A journal line is never changed; post a reversal.');
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A journal line is never deleted; post a reversal.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A journal line is never deleted; post a reversal.');
    }

    public function hardDelete(int $id): bool
    {
        throw new LedgerException('A journal line is never deleted; post a reversal.');
    }

    /**
     * Every debit the ledger holds, summed, as the decimal string the
     * database answers: the widest sum there is, which
     * JournalService::validateSize() asks before a large entry.
     */
    public function totalDebits(): string
    {
        $sum = $this->db->get_var($this->db->prepare('SELECT COALESCE(SUM(debit), 0) FROM %i', $this->table));

        return is_string($sum) && $sum !== '' ? $sum : '0';
    }
}
