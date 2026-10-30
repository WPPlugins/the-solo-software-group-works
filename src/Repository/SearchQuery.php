<?php
// src/Repository/SearchQuery.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Utils\Log;

/**
 * Reusable search utility for repository queries.
 *
 * Handles term sanitization, multi-term tokenization,
 * email/phone detection, LIKE clause generation, JOINs,
 * relevance scoring, and result sorting.
 *
 * Two execution modes:
 * - orderedIds(): lightweight SELECT for pagination (no hydration)
 * - models(): full SELECT with hydration for callers needing objects
 *
 * search() wraps models() with an optional deleted_at filter.
 *
 * AI Integration (future):
 * AI query tools may call SearchQuery directly for cross-module
 * natural language search. Consider a static factory:
 *   SearchQuery::forModule('invoices')
 * that resolves the repo and config automatically, giving AI
 * tool classes a clean entry point without repo instantiation.
 */
class SearchQuery
{
    private const PHONE_MIN_DIGITS = 7;

    private const RELEVANCE_EXACT   = 3;
    private const RELEVANCE_PREFIX  = 2;
    private const RELEVANCE_CONTAINS = 1;

    private AbstractRepository $repo;
    private SearchConfig $config;
    private \wpdb $db;

    public function __construct(AbstractRepository $repo, SearchConfig $config)
    {
        $this->repo   = $repo;
        $this->config = $config;
        $this->db     = $repo->getDb();
    }

    /* -- Public API -------------------------------------------------------- */

    /**
     * Lightweight search returning ordered IDs only.
     * No model hydration -- for findPaginated's withOrderedIds.
     *
     * @return int[]
     */
    public function orderedIds(string $term, ?SortCriteria $sort = null): array
    {
        $term = $this->sanitize($term);
        if ($term === '') {
            return [];
        }

        $type = $this->detectType($term);
        [$where, $params] = $this->buildWhere($term, $type);

        if ($where === '') {
            return [];
        }

        $query = $this->buildQuery($where, $params);
        $query->select($this->buildIdSelect());

        [$sql, $qbParams] = $query->toSelectSql();
        if ($sql === '') {
            return [];
        }

        $rows = $this->executeRaw($sql, $qbParams);
        if (empty($rows)) {
            return [];
        }

        $tokens = ($type === 'text') ? $this->tokenize($term) : [$term];
        $scored = $this->scoreRows($rows, $tokens);

        return $this->sortAndExtractIds($scored, $sort);
    }

    /**
     * Full search returning hydrated models.
     *
     * @return \TSSG\Works\Model\AbstractModel[]
     */
    public function models(string $term): array
    {
        $term = $this->sanitize($term);
        if ($term === '') {
            return [];
        }

        $type = $this->detectType($term);
        [$where, $params] = $this->buildWhere($term, $type);

        if ($where === '') {
            return [];
        }

        $query = $this->buildQuery($where, $params);

        return $this->repo->execute($query);
    }

    /**
     * Models with deleted_at filter applied.
     * Wraps models() and removes soft-deleted results unless
     * the config allows them (e.g., immutable ledger records).
     *
     * @return \TSSG\Works\Model\AbstractModel[]
     */
    public function search(string $term): array
    {
        $results = $this->models($term);

        if ($this->config->includeDeleted) {
            return $results;
        }

        return array_values(array_filter(
            $results,
            fn($m) => ($m->deleted_at ?? null) === null
        ));
    }

    /* -- Term processing --------------------------------------------------- */

    /**
     * Strip WordPress magic-quote slashes and trim whitespace.
     */
    private function sanitize(string $term): string
    {
        return stripslashes(trim($term));
    }

    /**
     * Detect whether the term is an email, phone, or text.
     */
    private function detectType(string $term): string
    {
        if ($this->config->emailColumn !== null
            && filter_var($term, FILTER_VALIDATE_EMAIL)
        ) {
            return 'email';
        }

        if ($this->config->phoneColumn !== null) {
            $digits = preg_replace('/\D+/', '', $term);
            if (strlen($digits) >= self::PHONE_MIN_DIGITS) {
                return 'phone';
            }
        }

        return 'text';
    }

    /**
     * Split term into tokens on whitespace. Hyphens are
     * preserved (Mary-Anne stays intact). Quotes, commas,
     * and other punctuation are stripped from each token.
     *
     * @return string[]
     */
    private function tokenize(string $term): array
    {
        $term   = str_replace('"', '', $term);
        $words  = preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY);
        $tokens = [];

        foreach ($words as $word) {
            $word = trim($word, '.,;:!?\'');
            if ($word !== '') {
                $tokens[] = $word;
            }
        }

        return $tokens;
    }

    /* -- WHERE clause building --------------------------------------------- */

    /**
     * Dispatch to the appropriate WHERE builder by term type.
     *
     * @return array{0: string, 1: array}
     */
    private function buildWhere(string $term, string $type): array
    {
        return match ($type) {
            'email' => $this->buildEmailWhere($term),
            'phone' => $this->buildPhoneWhere($term),
            default => $this->buildTextWhere($term),
        };
    }

    /**
     * Email: exact match on the email column, plus LIKE
     * fallback on all search targets.
     *
     * @return array{0: string, 1: array}
     */
    private function buildEmailWhere(string $email): array
    {
        $col = $this->qualifyColumn($this->config->emailColumn);

        [$likes, $likeParams] = $this->likeClauses($email);

        $clauses = array_merge(["{$col} = %s"], $likes);
        $params  = array_merge([$email], $likeParams);

        return ['(' . implode(' OR ', $clauses) . ')', $params];
    }

    /**
     * Phone: digit-stripped match on the phone column, plus
     * LIKE fallback on all search targets.
     *
     * @return array{0: string, 1: array}
     */
    private function buildPhoneWhere(string $term): array
    {
        $digits    = preg_replace('/\D+/', '', $term);
        $col       = $this->qualifyColumn($this->config->phoneColumn);
        $digitLike = '%' . $this->db->esc_like($digits) . '%';

        [$likes, $likeParams] = $this->likeClauses($term);

        $clauses = array_merge(["{$col} = %s", "{$col} LIKE %s"], $likes);
        $params  = array_merge([$digits, $digitLike], $likeParams);

        return ['(' . implode(' OR ', $clauses) . ')', $params];
    }

    /**
     * Text: multi-term AND matching. Each token must match
     * at least one column.
     *
     * @return array{0: string, 1: array}
     */
    private function buildTextWhere(string $term): array
    {
        $tokens = $this->tokenize($term);
        if (empty($tokens)) {
            return ['', []];
        }

        $groups = [];
        $params = [];

        foreach ($tokens as $token) {
            [$clauses, $tokenParams] = $this->likeClauses($token);

            $groups[] = '(' . implode(' OR ', $clauses) . ')';
            $params   = array_merge($params, $tokenParams);
        }

        return [implode(' AND ', $groups), $params];
    }

    /**
     * A LIKE clause per search target for one value, with its
     * params in the same order.
     *
     * WordPress saves a user's display_name with &, < and > as
     * entities and quotes as typed (pre_user_display_name runs
     * _wp_specialchars(), ENT_NOQUOTES), so "B&B" sits on disk as
     * "B&amp;B" and a LIKE on the typed value misses it. A target
     * the config lists as encoded also matches the value encoded
     * the same way, as a second clause; the typed value still
     * matches too, and every other target matches as typed only.
     *
     * @return array{0: string[], 1: string[]}
     */
    private function likeClauses(string $value): array
    {
        $like        = '%' . $this->db->esc_like($value) . '%';
        $encoded     = htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8', false);
        $encodedLike = '%' . $this->db->esc_like($encoded) . '%';
        $clauses     = [];
        $params      = [];

        foreach ($this->config->allSearchTargets() as $target) {
            $clauses[] = "{$target} LIKE %s";
            $params[]  = $like;

            if ($encoded !== $value
                && in_array($target, $this->config->encodedColumns, true)
            ) {
                $clauses[] = "{$target} LIKE %s";
                $params[]  = $encodedLike;
            }
        }

        return [$clauses, $params];
    }

    /* -- Query assembly ---------------------------------------------------- */

    /**
     * Build a QueryBuilder with JOINs and search WHERE applied.
     */
    private function buildQuery(string $where, array $params): QueryBuilder
    {
        $query = $this->repo->query();

        foreach ($this->config->joins as $join) {
            $query->join($join->clause, $join->table);
        }

        $query->wherePrepared($where, ...$params);

        return $query;
    }

    /**
     * Build SELECT clause for orderedIds mode.
     * Includes id, sort fields, own searchable columns (for
     * relevance scoring), and joined columns with aliases.
     */
    private function buildIdSelect(): string
    {
        $prefix = $this->config->hasJoins() ? 't.' : '';
        $parts  = [$prefix . 'id'];
        $seen   = ['id' => true];

        // Sort fields
        foreach ($this->config->dateFields as $field) {
            if (!isset($seen[$field])) {
                $parts[]      = $prefix . $field;
                $seen[$field] = true;
            }
        }

        // Own searchable columns (for relevance scoring)
        foreach ($this->config->columns as $col) {
            if (!isset($seen[$col])) {
                $parts[]    = $prefix . $col;
                $seen[$col] = true;
            }
        }

        // Joined columns with aliases
        foreach ($this->config->joinColumnAliases() as $col => $alias) {
            $parts[] = "{$col} AS {$alias}";
        }

        return implode(', ', $parts);
    }

    /**
     * Prefix a bare column name with 't.' when JOINs are present.
     */
    private function qualifyColumn(string $column): string
    {
        if ($this->config->hasJoins() && !str_contains($column, '.')) {
            return 't.' . $column;
        }
        return $column;
    }

    /**
     * Execute raw SQL and return associative rows.
     *
     * @return array<int, array<string, mixed>>
     */
    private function executeRaw(string $sql, array $params): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        if ($rows === null && $this->db->last_error !== '') {
            Log::debug('[SearchQuery] SQL error: ' . $this->db->last_error);
        }

        return $rows ?: [];
    }

    /* -- Relevance scoring ------------------------------------------------- */

    /**
     * Add a _relevance score to each result row.
     */
    private function scoreRows(array $rows, array $tokens): array
    {
        $keys = $this->getScoreColumnKeys();

        foreach ($rows as &$row) {
            $row['_relevance'] = $this->scoreRow($row, $tokens, $keys);
        }
        unset($row);

        return $rows;
    }

    /**
     * Score a single row against all tokens across columns.
     * Exact match > starts-with > contains.
     */
    private function scoreRow(array $row, array $tokens, array $columnKeys): int
    {
        $score = 0;

        foreach ($tokens as $token) {
            $lower = mb_strtolower($token);

            foreach ($columnKeys as $key) {
                $value = $row[$key] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }

                $valueLower = mb_strtolower((string) $value);

                if ($valueLower === $lower) {
                    $score += self::RELEVANCE_EXACT;
                } elseif (str_starts_with($valueLower, $lower)) {
                    $score += self::RELEVANCE_PREFIX;
                } elseif (str_contains($valueLower, $lower)) {
                    $score += self::RELEVANCE_CONTAINS;
                }
            }
        }

        return $score;
    }

    /**
     * Row keys to check for relevance scoring.
     * Own columns use bare names (SELECT t.title => row key 'title').
     * Joined columns use their alias (SELECT c.title AS _c_title).
     *
     * @return string[]
     */
    private function getScoreColumnKeys(): array
    {
        $keys = [];

        foreach ($this->config->columns as $col) {
            $keys[] = $col;
        }

        foreach ($this->config->joinColumnAliases() as $alias) {
            $keys[] = $alias;
        }

        return $keys;
    }

    /* -- Sorting ----------------------------------------------------------- */

    /**
     * Sort scored rows and extract IDs.
     * With explicit sort: user sort primary, relevance tiebreaker.
     * Without: relevance primary, default sort secondary.
     *
     * @return int[]
     */
    private function sortAndExtractIds(array $rows, ?SortCriteria $sort): array
    {
        usort($rows, function (array $a, array $b) use ($sort) {
            if ($sort) {
                $cmp = $this->compareField($a, $b, $sort->field, $sort->direction);
                if ($cmp !== 0) {
                    return $cmp;
                }
                return ($b['_relevance'] ?? 0) <=> ($a['_relevance'] ?? 0);
            }

            $cmp = ($b['_relevance'] ?? 0) <=> ($a['_relevance'] ?? 0);
            if ($cmp !== 0) {
                return $cmp;
            }

            return $this->compareField(
                $a, $b,
                $this->config->defaultSortField,
                $this->config->defaultSortDirection
            );
        });

        return array_map(fn(array $row) => (int) $row['id'], $rows);
    }

    /**
     * Compare two rows by a single field with direction.
     * Date fields use strtotime; everything else uses strcmp.
     */
    private function compareField(
        array $a,
        array $b,
        string $field,
        string $direction
    ): int {
        $dir = strtoupper($direction) === 'ASC' ? 1 : -1;
        $vA  = $a[$field] ?? null;
        $vB  = $b[$field] ?? null;

        $cmp = in_array($field, $this->config->dateFields, true)
            ? strtotime($vA ?? '1970-01-01') <=> strtotime($vB ?? '1970-01-01')
            : strcmp((string) ($vA ?? ''), (string) ($vB ?? ''));

        return $cmp * $dir;
    }
}
