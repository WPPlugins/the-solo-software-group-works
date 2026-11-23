<?php
// src/Repository/BankLineRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the line's reconciliation date and is thrown to code,
// caught by the dispatch envelope or logged; none is written into HTML.

use TSSG\Works\Af\Database\Tables\BankAccountTable;
use TSSG\Works\Af\Database\Tables\BankMatchTable;
use TSSG\Works\Af\Database\Tables\JournalEntryTable;
use TSSG\Works\Af\Database\Tables\JournalLineTable;
use TSSG\Works\Af\Database\Tables\PostingTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\BankLine;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Reconciliation;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Statement lines (modules/banking.md 3 and 5). Every SQL the module
 * runs over lines lives here: the worklist's filters and counts, the
 * import's INSERT IGNORE against the dedupe index, the candidate
 * queries CandidateFinder calls (the unclaimed legs on a ledger
 * account, the legs no line explains, the other side of a transfer),
 * the reconciliation's state moves and the reconciled check the
 * journal's reverse() asks before it reverses an entry a reconciled
 * line names. The refusals are code: update() throws for a column
 * written at import and for any change to a reconciled line, whose
 * way out is a reopen (reopenReconciliation()), and the soft delete
 * throws, since a line is excluded, never trashed. The walk reads
 * changedSince().
 */
final class BankLineRepository extends AbstractRepository
{
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_bank_lines';
    protected ?string $modelClass = BankLine::class;

    /** The one match_source the matcher writes (BankLine::MATCH_SOURCE_JOURNAL_LINE). */
    private const SOURCE_JOURNAL_LINE = 'journal_line';

    /** The states the proposal filter reads from the proposal JSON. */
    private const PROPOSAL_KIND_PATH   = '$.kind';
    private const PROPOSAL_SOURCE_PATH = '$.source';

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['description', 'payee', 'external_id'],
            dateFields: ['posted_on', 'created_at'],
            defaultSortField: 'posted_on',
            defaultSortDirection: 'DESC',
        );
    }

    // -- The worklist's reads

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $sort  = $this->declaredSort($sort);
        $query = $this->listQuery($filters, $viewMode, $sort);

        $query->sort($sort)->thenBy('id', 'DESC')->paginate($perPage, $page);

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        return $this->executeCount($this->listQuery($filters, $viewMode, null));
    }

    /** The signed total of the lines the filter names, as a decimal string for Money: the strip's net. */
    public function sumFiltered(FilterCollection $filters): string
    {
        $value = $this->aggregate($this->listQuery($filters, 'default', null), 'SUM', 'amount');

        return $value === null || $value === '' ? '0' : (string) $value;
    }

    /**
     * Every id the filter names, oldest first: what Confirm all
     * confident and Exclude selected walk.
     *
     * @return int[]
     */
    public function idsFiltered(FilterCollection $filters, int $limit = 500): array
    {
        [$sql, $params] = $this->listQuery($filters, 'default', null)
            ->select('id')
            ->sortBy('posted_on', 'ASC')
            ->thenBy('id', 'ASC')
            ->limit(max(1, $limit))
            ->toSelectSql();

        return array_map('intval', $this->db->get_col($this->db->prepare($sql, $params)) ?: []);
    }

    /**
     * The worklist's query (modules/banking.md 4): the account, the
     * state, the direction, the date window, the proposal shape read
     * out of the JSON, the rule and the search, each read off the
     * collection before the column filters reach the builder.
     */
    private function listQuery(FilterCollection $filters, string $viewMode, ?SortCriteria $sort): QueryBuilder
    {
        $direction = (string) $filters->getValue('direction', '');
        $from      = (string) $filters->getValue('posted_from', '');
        $to        = (string) $filters->getValue('posted_to', '');
        $proposal  = (string) $filters->getValue('proposal', '');
        $state     = (string) $filters->getValue('state', '');
        $expanded  = $filters->expand($this->modelClass);
        foreach (['direction', 'posted_from', 'posted_to', 'proposal', 'state'] as $own) {
            $expanded->remove($own);
        }

        $query = $this->query();

        // The worklist opens on the work: no state named reads New, and
        // Every state is asked for as all (modules/banking.md 4).
        if ($state === '') {
            $state = BankLine::STATE_NEW;
        }
        if ($state !== 'all') {
            $query->wherePrepared('state = %s', $state);
        }
        if ($direction === 'in') {
            $query->where('amount > 0');
        } elseif ($direction === 'out') {
            $query->where('amount < 0');
        }
        if ($from !== '') {
            $query->wherePrepared('posted_on >= %s', $from);
        }
        if ($to !== '') {
            $query->wherePrepared('posted_on <= %s', $to);
        }

        $this->whereProposal($query, $proposal);

        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    /** Matched, Suggested, Needs a look, Rule or Model, read from the proposal's kind and source. */
    private function whereProposal(QueryBuilder $query, string $proposal): void
    {
        switch ($proposal) {
            case 'matched':
                $query->wherePrepared('JSON_UNQUOTE(JSON_EXTRACT(proposal, %s)) = %s', self::PROPOSAL_KIND_PATH, BankLine::PROPOSAL_MATCH);
                break;
            case 'suggested':
                $query->wherePrepared('proposal IS NOT NULL AND JSON_UNQUOTE(JSON_EXTRACT(proposal, %s)) <> %s AND JSON_UNQUOTE(JSON_EXTRACT(proposal, %s)) IN (%s, %s, %s)', self::PROPOSAL_KIND_PATH, BankLine::PROPOSAL_MATCH, self::PROPOSAL_SOURCE_PATH, BankLine::SOURCE_RULE, BankLine::SOURCE_MODEL, BankLine::SOURCE_HISTORY);
                break;
            case 'needs':
                $query->wherePrepared('(proposal IS NULL OR JSON_EXTRACT(proposal, %s) IS NULL)', self::PROPOSAL_KIND_PATH);
                break;
            case 'rule':
            case 'model':
                $query->wherePrepared('JSON_UNQUOTE(JSON_EXTRACT(proposal, %s)) = %s', self::PROPOSAL_SOURCE_PATH, $proposal);
                break;
        }
    }

    // -- Raw cells

    /**
     * Lines that keep their file's cells, after $afterId and oldest
     * first: the 3.0.0 step that masks an account number reads them a
     * page at a time (AfUpgradeSteps::maskAccountNumbers()).
     *
     * @return list<array{id: int, raw: string}>
     */
    public function rawAfter(int $afterId, int $limit): array
    {
        $rows = (array) $this->db->get_results($this->db->prepare(
            'SELECT id, raw FROM %i WHERE id > %d AND raw IS NOT NULL ORDER BY id ASC LIMIT %d',
            $this->table,
            $afterId,
            $limit
        ), ARRAY_A);

        return array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'raw' => (string) $row['raw']], $rows);
    }

    /** One line's cells written back, its stamp kept: a mask is no edit of the line. */
    public function writeRaw(int $id, string $raw): void
    {
        $this->db->query($this->db->prepare(
            'UPDATE %i SET raw = %s, updated_at = updated_at WHERE id = %d',
            $this->table,
            $raw,
            $id
        ));
    }

    // -- Counts

    public function countForAccount(int $bankAccountId): int
    {
        return $this->executeCount($this->query()->filter('bank_account_id', $bankAccountId));
    }

    /** New lines across the live accounts, or on one account; the To review pill and figure. */
    public function countNew(?int $bankAccountId = null): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM %i l
             INNER JOIN %i a ON a.id = l.bank_account_id
             WHERE l.state = %s AND a.draft = 0 AND a.archived_at IS NULL"
            . ($bankAccountId !== null ? ' AND l.bank_account_id = %d' : ''),
            ...array_merge([$this->table, BankAccountTable::tableName(), BankLine::STATE_NEW], $bankAccountId !== null ? [$bankAccountId] : [])
        ));
    }

    /** New lines across the live accounts dated inside a window: what the year-end checklist still wants reviewed (modules/taxes.md 5). */
    public function countNewBetween(string $from, string $to): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM %i l
             INNER JOIN %i a ON a.id = l.bank_account_id
             WHERE l.state = %s AND a.draft = 0 AND a.archived_at IS NULL
               AND l.posted_on BETWEEN %s AND %s",
            $this->table,
            BankAccountTable::tableName(),
            BankLine::STATE_NEW,
            $from,
            $to
        ));
    }

    /** The signed total of the new lines across the live accounts, as a decimal string for Money. */
    public function sumNew(?int $bankAccountId = null): string
    {
        $value = $this->db->get_var($this->db->prepare(
            "SELECT COALESCE(SUM(l.amount), 0) FROM %i l
             INNER JOIN %i a ON a.id = l.bank_account_id
             WHERE l.state = %s AND a.draft = 0 AND a.archived_at IS NULL"
            . ($bankAccountId !== null ? ' AND l.bank_account_id = %d' : ''),
            ...array_merge([$this->table, BankAccountTable::tableName(), BankLine::STATE_NEW], $bankAccountId !== null ? [$bankAccountId] : [])
        ));

        return $value === null || $value === '' ? '0' : (string) $value;
    }

    /**
     * The signed total of the new lines dated through a day, by the
     * ledger account each bank row stands on: what the balance sheet
     * shows beside a bank account as still awaiting review
     * (modules/reports.md 10). Live accounts only; one with nothing
     * waiting is absent.
     *
     * @return array<int, string> ledger account id => decimal string
     */
    public function sumNewByLedgerAccount(string $through): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT a.account_id, COALESCE(SUM(l.amount), 0) AS amount FROM %i l
                 INNER JOIN %i a ON a.id = l.bank_account_id
                 WHERE l.state = %s AND a.draft = 0 AND a.archived_at IS NULL AND a.account_id IS NOT NULL
                   AND l.posted_on <= %s
                 GROUP BY a.account_id
                 HAVING COALESCE(SUM(l.amount), 0) <> 0',
                $this->table,
                BankAccountTable::tableName(),
                BankLine::STATE_NEW,
                $through
            ),
            ARRAY_A
        );

        $sums = [];
        foreach ($rows ?: [] as $row) {
            $sums[(int) $row['account_id']] = (string) $row['amount'];
        }

        return $sums;
    }

    /**
     * New lines per account in one read, for the list's rows and the
     * Cash panel; an account with none is absent.
     *
     * @return array<int, int> bank account id => count
     */
    public function countNewByAccount(): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT bank_account_id, COUNT(*) AS c FROM %i WHERE state = %s GROUP BY bank_account_id',
                $this->table,
                BankLine::STATE_NEW
            ),
            ARRAY_A
        );

        $counts = [];
        foreach ($rows ?: [] as $row) {
            $counts[(int) $row['bank_account_id']] = (int) $row['c'];
        }

        return $counts;
    }

    /**
     * How many lines, excluded ones aside, carry each payee (the payee
     * column, else the bank's text), lower-cased: whether the Always do
     * this tick shows on a row (modules/banking.md 4), one read for a
     * page.
     *
     * @param list<string> $payees lower-cased
     * @return array<string, int>
     */
    public function payeeCounts(array $payees): array
    {
        $payees = array_values(array_unique(array_filter(array_map('strval', $payees), static fn(string $p): bool => $p !== '')));
        if ($payees === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($payees), '%s'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT LOWER(COALESCE(NULLIF(payee, ''), description)) AS p, COUNT(*) AS c FROM %i
                 WHERE state <> %s AND LOWER(COALESCE(NULLIF(payee, ''), description)) IN ($placeholders)
                 GROUP BY LOWER(COALESCE(NULLIF(payee, ''), description))",
                $this->table,
                BankLine::STATE_EXCLUDED,
                ...$payees
            ),
            ARRAY_A
        );

        $counts = [];
        foreach ($rows ?: [] as $row) {
            $counts[(string) $row['p']] = (int) $row['c'];
        }

        return $counts;
    }

    /**
     * The lines a closed reconciliation holds, oldest first: its
     * read-only page's list.
     *
     * @return BankLine[]
     */
    public function findByReconciliation(int $reconciliationId): array
    {
        return $this->execute(
            $this->query()
                ->filter('reconciliation_id', $reconciliationId)
                ->sortBy('posted_on', 'ASC')
        );
    }

    /**
     * The bank lines that deposited entries' legs: for each entry id
     * given, the matched line's date and its account's nickname, for
     * the Ledger panel's "Deposited to Operating Checking, Oct 12"
     * (modules/banking.md 4). A leg is claimed by a bank_matches row or
     * by a line's match_source pair; an entry with neither is absent.
     *
     * @param list<int> $entryIds
     * @return array<int, array{posted_on: string, nickname: string}> entry id => the deposit
     */
    public function depositsForEntries(array $entryIds): array
    {
        $entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds), static fn(int $id): bool => $id > 0)));
        if ($entryIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($entryIds), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT jl.entry_id, bl.posted_on, a.nickname
                 FROM %i jl
                 INNER JOIN %i bl ON (bl.match_source = %s AND bl.match_id = jl.id)
                     OR bl.id IN (SELECT bm.bank_line_id FROM %i bm WHERE bm.journal_line_id = jl.id)
                 INNER JOIN %i a ON a.id = bl.bank_account_id
                 WHERE bl.state IN (%s, %s, %s)
                   AND jl.entry_id IN ($placeholders)
                 ORDER BY bl.posted_on ASC",
                JournalLineTable::tableName(),
                $this->table,
                self::SOURCE_JOURNAL_LINE,
                BankMatchTable::tableName(),
                BankAccountTable::tableName(),
                BankLine::STATE_MATCHED,
                BankLine::STATE_CATEGORISED,
                BankLine::STATE_RECONCILED,
                ...$entryIds
            ),
            ARRAY_A
        );

        $deposits = [];
        foreach ($rows ?: [] as $row) {
            $deposits[(int) $row['entry_id']] ??= ['posted_on' => (string) $row['posted_on'], 'nickname' => (string) $row['nickname']];
        }

        return $deposits;
    }

    /** The latest line date an account holds, which Imported through reads; null while it has none. */
    public function maxPostedOn(int $bankAccountId): ?string
    {
        $value = $this->db->get_var($this->db->prepare('SELECT MAX(posted_on) FROM %i WHERE bank_account_id = %d', $this->table, $bankAccountId));

        return $value === null || $value === '' ? null : (string) $value;
    }

    // -- The import's reads and write

    /**
     * The dedupe keys an account already holds among those given, for
     * the preview's "4 already imported" before anything is written.
     *
     * @param list<string> $keys
     * @return list<string>
     */
    /**
     * The id-bearing lines of an account on the given dates, for the
     * inserter's content check in the other direction: a file without
     * source ids arriving after one with them (BANKING.md 1, Nothing
     * twice). Few lines share a date, so the comparison runs in PHP.
     *
     * @param list<string> $dates Y-m-d
     * @return list<array{posted_on: string, amount: string, description: string}>
     */
    public function findWithSourceIdOn(int $bankAccountId, array $dates): array
    {
        $dates = array_values(array_unique(array_filter(array_map('strval', $dates), fn(string $date) => $date !== '')));
        if ($dates === []) {
            return [];
        }

        $found = [];
        foreach (array_chunk($dates, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '%s'));
            $rows         = $this->db->get_results($this->db->prepare(
                "SELECT posted_on, amount, description FROM %i WHERE bank_account_id = %d AND external_id <> '' AND posted_on IN ($placeholders) ORDER BY id ASC",
                array_merge([$this->table, $bankAccountId], $chunk)
            ), ARRAY_A);
            foreach ($rows ?: [] as $row) {
                $found[] = [
                    'posted_on'   => (string) $row['posted_on'],
                    'amount'      => (string) $row['amount'],
                    'description' => (string) $row['description'],
                ];
            }
        }

        return $found;
    }

    public function existingKeys(int $bankAccountId, array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), fn(string $key) => $key !== '')));
        if ($keys === []) {
            return [];
        }

        $found = [];
        foreach (array_chunk($keys, 500) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '%s'));
            $rows         = $this->db->get_col($this->db->prepare(
                "SELECT dedupe_key FROM %i WHERE bank_account_id = %d AND dedupe_key IN ($placeholders)",
                array_merge([$this->table, $bankAccountId], $chunk)
            ));
            foreach ($rows ?: [] as $key) {
                $found[] = (string) $key;
            }
        }

        return $found;
    }

    /**
     * One line against the dedupe index: the id of the row written,
     * or null when the index already held the key, which the import
     * counts as already imported and never inserts (BANKING.md 5).
     *
     * @param array<string, mixed> $row the columns LineInserter prepared
     */
    public function insertIgnore(array $row): ?int
    {
        $now = current_time('mysql');
        $raw = (string) ($row['raw'] ?? '');

        // The raw column is JSON, which the database checks on the way
        // in, so a line with no raw row (a pull's, a draft's) writes
        // NULL there rather than a blank nullBlanks() would clear.
        $params = [
            $this->table,
            (int) $row['bank_account_id'],
            (int) ($row['statement_id'] ?? 0),
            (string) $row['posted_on'],
            (string) $row['amount'],
            (string) $row['description'],
            (string) ($row['payee'] ?? ''),
            (string) ($row['external_id'] ?? ''),
            (string) ($row['balance_after'] ?? ''),
        ];
        if ($raw !== '') {
            $params[] = $raw;
        }
        array_push(
            $params,
            (string) $row['dedupe_key'],
            (string) ($row['state'] ?? BankLine::STATE_NEW),
            (string) ($row['exclude_reason'] ?? ''),
            $now,
            $now
        );

        $result = $this->db->query($this->db->prepare(
            'INSERT IGNORE INTO %i
                (bank_account_id, statement_id, posted_on, amount, description, payee, external_id, balance_after, raw, dedupe_key, state, exclude_reason, created_at, updated_at)
             VALUES (%d, %d, %s, %s, %s, %s, %s, %s, ' . ($raw !== '' ? '%s' : 'NULL') . ', %s, %s, %s, %s, %s)',
            ...$params
        ));

        if ($result === false || $this->db->rows_affected < 1) {
            return null;
        }

        $id = (int) $this->db->insert_id;
        $this->nullBlanks($id);

        return $id;
    }

    /**
     * The optional columns the insert wrote as blanks become NULL, as
     * every other row holds them. updated_at keeps the insert's stamp:
     * left out, the database would write its own clock's, and the walk
     * that pages by updated_at (changedSince()) reads the site's.
     */
    private function nullBlanks(int $id): void
    {
        $this->db->query($this->db->prepare(
            "UPDATE %i SET
                statement_id   = NULLIF(statement_id, 0),
                payee          = NULLIF(payee, ''),
                external_id    = NULLIF(external_id, ''),
                balance_after  = NULLIF(balance_after, ''),
                raw            = NULLIF(raw, ''),
                exclude_reason = NULLIF(exclude_reason, ''),
                updated_at     = updated_at
             WHERE id = %d",
            $this->table,
            $id
        ));
    }

    // -- Lookups

    /**
     * @return BankLine[]
     */
    public function findNew(int $bankAccountId, int $limit = 500): array
    {
        return $this->execute(
            $this->query()
                ->filter('bank_account_id', $bankAccountId)
                ->filter('state', BankLine::STATE_NEW)
                ->sortBy('posted_on', 'ASC')
                ->thenBy('id', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * An account's lines dated through a day in the states given,
     * oldest first: the reconciliation's cleared and still-to-review
     * sections.
     *
     * @param list<string> $states
     * @return BankLine[]
     */
    public function findThrough(int $bankAccountId, string $through, array $states): array
    {
        if ($states === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($states), '%s'));

        return $this->execute(
            $this->query()
                ->filter('bank_account_id', $bankAccountId)
                ->wherePrepared('posted_on <= %s', $through)
                ->wherePrepared("state IN ($placeholders)", ...$states)
                ->sortBy('posted_on', 'ASC')
                ->thenBy('id', 'ASC')
        );
    }

    /**
     * The latest lines a rule applied to, for the rule page's sidebar.
     *
     * @return BankLine[]
     */
    public function findForRule(int $ruleId, int $limit = 10): array
    {
        return $this->execute(
            $this->query()
                ->filter('rule_id', $ruleId)
                ->sortBy('posted_on', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    public function countForRule(int $ruleId): int
    {
        return $this->executeCount($this->query()->filter('rule_id', $ruleId));
    }

    /**
     * The confirmed categorisations, newest first, which the history
     * finder compares payees against and the categoriser hands the
     * model as examples (modules/banking.md 5 and 9).
     *
     * @return BankLine[]
     */
    /**
     * The new lines nothing has proposed for and the model has not been
     * asked about, for the import's categorise pass and the worklist's
     * Ask the assistant (AI_IN_BOOKS.md 3.3); one account's or every
     * account's.
     *
     * @return BankLine[]
     */
    public function findNewUnproposed(?int $bankAccountId, int $limit = 200): array
    {
        $query = $this->query()
            ->filter('state', BankLine::STATE_NEW)
            ->where('proposal IS NULL')
            ->sortBy('posted_on', 'ASC')
            ->thenBy('id', 'ASC')
            ->limit(max(1, $limit));
        if ($bankAccountId !== null && $bankAccountId > 0) {
            $query->filter('bank_account_id', $bankAccountId);
        }

        return $this->execute($query);
    }

    public function countNewUnproposed(?int $bankAccountId): int
    {
        $sql    = 'SELECT COUNT(*) FROM %i WHERE state = %s AND proposal IS NULL';
        $params = [$this->table, BankLine::STATE_NEW];
        if ($bankAccountId !== null && $bankAccountId > 0) {
            $sql     .= ' AND bank_account_id = %d';
            $params[] = $bankAccountId;
        }

        return (int) $this->db->get_var($this->db->prepare($sql, ...$params));
    }

    public function findRecentCategorised(int $limit = 500): array
    {
        return $this->execute(
            $this->query()
                ->wherePrepared('state IN (%s, %s)', BankLine::STATE_CATEGORISED, BankLine::STATE_RECONCILED)
                ->wherePrepared('JSON_UNQUOTE(JSON_EXTRACT(proposal, %s)) = %s', self::PROPOSAL_KIND_PATH, BankLine::PROPOSAL_CATEGORISE)
                ->sortBy('confirmed_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * The other side of a transfer: a new line on another live account
     * with the opposite amount inside the window, nearest first.
     *
     * @return BankLine[]
     */
    public function findTransferSides(int $bankAccountId, string $amount, string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT l.* FROM %i l
                 INNER JOIN %i a ON a.id = l.bank_account_id
                 WHERE l.bank_account_id <> %d
                   AND a.draft = 0 AND a.archived_at IS NULL AND a.kind <> %s
                   AND l.state = %s
                   AND l.amount = %s
                   AND l.posted_on BETWEEN %s AND %s
                 ORDER BY l.posted_on ASC, l.id ASC
                 LIMIT 10",
                $this->table,
                BankAccountTable::tableName(),
                $bankAccountId,
                'processor',
                BankLine::STATE_NEW,
                $amount,
                $from,
                $to
            ),
            ARRAY_A
        );

        return array_map(fn(array $row) => $this->hydrateRow($row), $rows ?: []);
    }

    // -- The candidate legs (modules/banking.md 5)

    /**
     * The journal legs on a ledger account no line claims: on the side
     * given, for one amount or any (an empty string), dated inside a
     * window, nearest the line's date first, on a live entry (not a
     * reversal, not reversed, not an opening or closing entry), and
     * not already explained: named by a line's match_source pair, by a
     * bank_matches row, or posted by a line of the same account as its
     * own entry. The posting row beside each leg says what the entry
     * is (source_type, reference). Several sources narrow the posting
     * kind, which the Undeposited Funds finder uses.
     *
     * @param list<string> $sources posting source types, [] for any
     * @return list<array<string, mixed>>
     */
    public function findUnclaimedLegs(int $ledgerAccountId, string $side, string $amount, string $from, string $to, string $near, array $sources = [], int $limit = 20): array
    {
        $column  = $side === 'debit' ? 'l.debit' : 'l.credit';
        $params  = [
            JournalLineTable::tableName(),
            JournalEntryTable::tableName(),
            PostingTable::tableName(),
            $ledgerAccountId,
        ];
        $where   = '';

        if ($amount !== '') {
            $where   .= " AND $column = %s";
            $params[] = $amount;
        } else {
            $where .= " AND $column > 0";
        }

        $where   .= ' AND e.entry_date BETWEEN %s AND %s';
        $params[] = $from;
        $params[] = $to;

        // The clauses and their values in the statement's own order: the
        // source filter sits inside the WHERE the account clause opens,
        // before the kinds and the claims.
        if ($sources !== []) {
            $where .= ' AND p.source_type IN (' . implode(', ', array_fill(0, count($sources), '%s')) . ')';
            foreach ($sources as $source) {
                $params[] = $source;
            }
        }

        $params[] = JournalEntry::KIND_REVERSAL;
        $params[] = JournalEntry::KIND_OPENING;
        $params[] = JournalEntry::KIND_CLOSING;
        $params[] = JournalEntryTable::tableName();
        $params[] = $this->table;
        $params[] = self::SOURCE_JOURNAL_LINE;
        $params[] = BankMatchTable::tableName();
        $params[] = $this->table;
        $params[] = BankAccountTable::tableName();
        $params[] = $near;
        $params[] = max(1, $limit);

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT l.id AS journal_line_id, l.entry_id, l.account_id, l.debit, l.credit, l.description,
                        l.client_ref, l.job_ref, l.vendor_id,
                        e.entry_date, e.kind, e.memo, e.reference AS entry_reference,
                        p.source_type, p.source_id, p.reference AS posting_reference
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i p ON p.journal_id = e.id
                 WHERE l.account_id = %d{$where}
                   AND e.kind NOT IN (%s, %s, %s)
                   AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.reverses_id = e.id)
                   AND NOT EXISTS (SELECT 1 FROM %i bl WHERE bl.match_source = %s AND bl.match_id = l.id)
                   AND NOT EXISTS (SELECT 1 FROM %i bm WHERE bm.journal_line_id = l.id)
                   AND NOT EXISTS (SELECT 1 FROM %i own INNER JOIN %i oa ON oa.id = own.bank_account_id
                                   WHERE own.journal_entry_id = e.id AND oa.account_id = l.account_id)
                 ORDER BY ABS(DATEDIFF(e.entry_date, %s)) ASC, e.entry_date ASC, l.id ASC
                 LIMIT %d",
                ...$params
            ),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /**
     * The legs on a ledger account through a day that no line explains,
     * for the reconciliation's In Books, not at the bank section: the
     * same claims as findUnclaimedLegs(), on either side, any amount.
     *
     * @return list<array<string, mixed>>
     */
    public function findUnexplainedLegs(int $ledgerAccountId, string $through, int $limit = 200): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT l.id AS journal_line_id, l.entry_id, l.account_id, l.debit, l.credit, l.description,
                        l.client_ref, l.job_ref, l.vendor_id,
                        e.entry_date, e.kind, e.memo, e.reference AS entry_reference,
                        p.source_type, p.source_id, p.reference AS posting_reference
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i p ON p.journal_id = e.id
                 WHERE l.account_id = %d
                   AND e.entry_date <= %s
                   AND e.kind NOT IN (%s, %s, %s)
                   AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.reverses_id = e.id)
                   AND NOT EXISTS (SELECT 1 FROM %i bl WHERE bl.match_source = %s AND bl.match_id = l.id)
                   AND NOT EXISTS (SELECT 1 FROM %i bm WHERE bm.journal_line_id = l.id)
                   AND NOT EXISTS (SELECT 1 FROM %i own INNER JOIN %i oa ON oa.id = own.bank_account_id
                                   WHERE own.journal_entry_id = e.id AND oa.account_id = l.account_id)
                 ORDER BY e.entry_date ASC, l.id ASC
                 LIMIT %d",
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                PostingTable::tableName(),
                $ledgerAccountId,
                $through,
                JournalEntry::KIND_REVERSAL,
                JournalEntry::KIND_OPENING,
                JournalEntry::KIND_CLOSING,
                JournalEntryTable::tableName(),
                $this->table,
                self::SOURCE_JOURNAL_LINE,
                BankMatchTable::tableName(),
                $this->table,
                BankAccountTable::tableName(),
                max(1, $limit)
            ),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /** True when a line's match_source pair or a bank_matches row already names the leg. */
    public function isLegClaimed(int $journalLineId, int $exceptLineId = 0): bool
    {
        $count = (int) $this->db->get_var($this->db->prepare(
            'SELECT (SELECT COUNT(*) FROM %i bl WHERE bl.match_source = %s AND bl.match_id = %d AND bl.id <> %d)
                  + (SELECT COUNT(*) FROM %i bm WHERE bm.journal_line_id = %d AND bm.bank_line_id <> %d)',
            $this->table,
            self::SOURCE_JOURNAL_LINE,
            $journalLineId,
            $exceptLineId,
            BankMatchTable::tableName(),
            $journalLineId,
            $exceptLineId
        ));

        return $count > 0;
    }

    /**
     * True when a reconciled line names the entry: as its own posting,
     * through the leg it matched, or through a split match
     * (modules/banking.md 5). JournalService::reverse() asks before it
     * reverses, and undo asks before it voids.
     */
    public function isReconciledEntry(int $entryId): bool
    {
        $count = (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i l
             WHERE l.state = %s
               AND (l.journal_entry_id = %d
                    OR (l.match_source = %s AND l.match_id IN (SELECT jl.id FROM %i jl WHERE jl.entry_id = %d))
                    OR l.id IN (SELECT bm.bank_line_id FROM %i bm WHERE bm.entry_id = %d))',
            $this->table,
            BankLine::STATE_RECONCILED,
            $entryId,
            self::SOURCE_JOURNAL_LINE,
            JournalLineTable::tableName(),
            $entryId,
            BankMatchTable::tableName(),
            $entryId
        ));

        return $count > 0;
    }

    /** The reconciliation a reconciled line naming the entry belongs to, for the refusal's date; null when none does. */
    public function reconciliationIdForEntry(int $entryId): ?int
    {
        $id = $this->db->get_var($this->db->prepare(
            'SELECT l.reconciliation_id FROM %i l
             WHERE l.state = %s
               AND (l.journal_entry_id = %d
                    OR (l.match_source = %s AND l.match_id IN (SELECT jl.id FROM %i jl WHERE jl.entry_id = %d))
                    OR l.id IN (SELECT bm.bank_line_id FROM %i bm WHERE bm.entry_id = %d))
             ORDER BY l.id ASC
             LIMIT 1',
            $this->table,
            BankLine::STATE_RECONCILED,
            $entryId,
            self::SOURCE_JOURNAL_LINE,
            JournalLineTable::tableName(),
            $entryId,
            BankMatchTable::tableName(),
            $entryId
        ));

        return $id === null || (int) $id <= 0 ? null : (int) $id;
    }

    // -- The reconciliation's moves

    /**
     * The cleared lines become reconciled under the reconciliation, in
     * one statement; a line in another state is left alone.
     *
     * @param list<int> $ids
     */
    public function setReconciled(array $ids, int $reconciliationId): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn(int $id) => $id > 0));
        if ($ids === []) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $result       = $this->db->query($this->db->prepare(
            "UPDATE %i SET state = %s, reconciliation_id = %d, updated_at = %s
             WHERE id IN ($placeholders) AND state IN (%s, %s)",
            array_merge(
                [$this->table, BankLine::STATE_RECONCILED, $reconciliationId, current_time('mysql')],
                $ids,
                [BankLine::STATE_MATCHED, BankLine::STATE_CATEGORISED]
            )
        ));

        return $result === false ? 0 : (int) $result;
    }

    /**
     * A reopen: every line of the reconciliation goes back to matched
     * or categorised by the decision it holds, and the column clears,
     * in one statement, which is the one write a reconciled line takes.
     */
    public function reopenReconciliation(int $reconciliationId): int
    {
        $result = $this->db->query($this->db->prepare(
            "UPDATE %i
             SET state = IF(JSON_UNQUOTE(JSON_EXTRACT(proposal, %s)) IN (%s, %s, %s), %s, %s),
                 reconciliation_id = NULL,
                 updated_at = %s
             WHERE reconciliation_id = %d AND state = %s",
            $this->table,
            self::PROPOSAL_KIND_PATH,
            BankLine::PROPOSAL_CATEGORISE,
            BankLine::PROPOSAL_SPLIT,
            BankLine::PROPOSAL_TRANSFER,
            BankLine::STATE_CATEGORISED,
            BankLine::STATE_MATCHED,
            current_time('mysql'),
            $reconciliationId,
            BankLine::STATE_RECONCILED
        ));

        return $result === false ? 0 : (int) $result;
    }

    // -- Refused writes

    /**
     * The import columns never change, and a reconciled line changes
     * only through a reopen: "This line is reconciled through Sep 30,
     * 2026. Reopen the reconciliation first." (modules/banking.md 5).
     */
    public function update(AbstractModel $model): bool
    {
        foreach (BankLine::IMPORT_COLUMNS as $field) {
            if ($model->isDirtyField($field)) {
                throw new LedgerException('What the bank wrote on a line never changes.');
            }
        }

        $stored = $this->findRaw((int) $model->id);
        if (is_array($stored) && (string) ($stored['state'] ?? '') === BankLine::STATE_RECONCILED) {
            throw new LedgerException($this->reconciledSentence((int) ($stored['reconciliation_id'] ?? 0)));
        }

        return parent::update($model);
    }

    /**
     * The reconciled refusal with the period end, for update() and for
     * ReviewService::undo(); $subject names the document where the
     * refusal is one's whose entry the line names
     * (PostableDocument::reconciledRefusal()).
     */
    public function reconciledSentence(int $reconciliationId, string $subject = 'This line'): string
    {
        return $subject . ' is reconciled through ' . $this->reconciledThrough($reconciliationId) . '. Reopen the reconciliation first.';
    }

    /** The statement date a reconciliation runs through, as a person reads it. */
    public function reconciledThrough(int $reconciliationId): string
    {
        $reconciliation = $reconciliationId > 0 ? Reconciliation::find($reconciliationId) : null;

        return $reconciliation instanceof Reconciliation ? FormatUtils::date((string) $reconciliation->period_end) : 'its statement date';
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A statement line is excluded, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A statement line is excluded, never trashed.');
    }
}
