<?php
// src/Repository/QueryBuilder.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Utils\Filter;
use TSSG\Works\Utils\FilterCollection;

/**
 * Fluent query builder for repository SQL generation.
 */
class QueryBuilder
{
    protected ?AbstractRepository $repo = null;
    protected array $filters    = [];
    protected array $wheres     = [];
    protected ?string $select   = null;
    protected array $joins      = [];
    protected array $joinTables = [];
    protected ?SortCriteria $sort = null;
    /** @var SortCriteria[] the keys after the sort, in the order they were added */
    protected array $thenBy     = [];
    protected ?int $limit       = null;
    protected ?int $offset      = null;
    protected array $orderedIds = [];

    public function __construct(AbstractRepository $repo)
    {
        $this->repo = $repo;
    }

    /* -- Column selection ------------------------------------------------- */

    /**
     * Set the SELECT columns. Defaults to '*' (or 't.*' when
     * JOINs are present).
     */
    public function select(string $columns): self
    {
        $this->select = $columns;
        return $this;
    }

    /* -- Filters ---------------------------------------------------------- */

    public function filter(string $key, mixed $value, string $operator = '='): self
    {
        $this->filters[$key] = new Filter($key, $value, $operator);
        return $this;
    }

    public function filters(FilterCollection $filters): self
    {
        foreach ($filters->all() as $key => $filter) {
            $this->filters[$key] = $filter;
        }
        return $this;
    }

    /**
     * LIKE filter with optional wildcard wrapping.
     */
    public function like(string $key, string $value, bool $wrapWildcards = true): self
    {
        $likeValue = $wrapWildcards ? "%{$value}%" : $value;
        $this->filters[$key] = new Filter($key, $likeValue, 'LIKE');
        return $this;
    }

    /**
     * Raw WHERE clause (safe strings only, no user input, and no
     * literal %: the finished statement goes through prepare(),
     * so a LIKE pattern belongs in wherePrepared()).
     */
    public function where(string $clause): static
    {
        $this->wheres[] = $clause;
        return $this;
    }

    /**
     * Prepared WHERE clause with wpdb::prepare() placeholders.
     *
     * Usage: ->wherePrepared('paid_at >= %s', $lower)
     */
    public function wherePrepared(string $clause, mixed ...$args): self
    {
        $this->wheres[] = $this->repo->getDb()->prepare($clause, ...$args);
        return $this;
    }

    public function excludeDrafts(): static
    {
        $this->wheres[] = "(draft = 0 OR draft IS NULL)";
        return $this;
    }

    public function excludeDeleted(): static
    {
        return $this->where('deleted_at IS NULL');
    }

    /* -- JOINs ------------------------------------------------------------ */

    /**
     * Append a JOIN clause that names its table as %i, bound to
     * $table: ->join('LEFT JOIN %i c ON c.id = t.client_id', $clients).
     * When at least one JOIN is present, the main table is aliased
     * as 't' and SELECT defaults to 't.*'.
     */
    public function join(string $clause, string $table): self
    {
        $this->joins[]      = $clause;
        $this->joinTables[] = $table;
        return $this;
    }

    /* -- Ordering / pagination -------------------------------------------- */

    /**
     * Preserved ID ordering (search results).
     */
    public function withOrderedIds(array $ids): self
    {
        $this->orderedIds = $ids;
        return $this;
    }

    /**
     * The sort. A second call replaces the first, and the keys
     * thenBy() added after it go with it: the order is what the last
     * sort said, then what followed it.
     */
    public function sort(?SortCriteria $sort): self
    {
        if ($sort !== null) {
            $this->sort   = $sort;
            $this->thenBy = [];
        }
        return $this;
    }

    public function sortBy(string $field, string $direction = 'DESC'): self
    {
        $this->sort   = new SortCriteria($field, $direction);
        $this->thenBy = [];
        return $this;
    }

    /**
     * A further key after the sort: what orders the rows the sort
     * leaves level, so a list reads the same way twice and a page of
     * it never repeats a row. Each is bound as %i, as the sort is.
     * Calling sortBy() twice does not do this: the second replaces
     * the first.
     */
    public function thenBy(string $field, string $direction): self
    {
        $this->thenBy[] = new SortCriteria($field, $direction);
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = $offset;
        return $this;
    }

    /**
     * Convenience: set limit + offset for a page of results.
     */
    public function paginate(int $perPage, int $page): self
    {
        $this->limit  = $perPage;
        $this->offset = ($page - 1) * $perPage;
        return $this;
    }

    public function getOrderedIds(): array
    {
        return $this->orderedIds;
    }

    /* -- SQL builders ----------------------------------------------------- */

    /**
     * Build SELECT SQL. Returns [sql, params].
     */
    public function toSelectSql(): array
    {
        return !empty($this->orderedIds)
            ? $this->buildOrderedIdsSql()
            : $this->buildStandardSql();
    }

    /**
     * Build COUNT SQL. Returns [sql, params].
     */
    public function toCountSql(): array
    {
        if (!empty($this->orderedIds)) {
            return $this->buildOrderedIdsCountSql();
        }

        [$where, $params] = $this->buildWhereClause(skipSearch: true);
        $from = $this->buildFromClause();

        $sql = "SELECT COUNT(*) FROM {$from} {$where}";

        return [$sql, $this->withFrom($params)];
    }

    /**
     * Build aggregate SQL (SUM, AVG, MAX, MIN, COUNT).
     * Returns [sql, params].
     */
    public function toAggregateSql(string $function, string $column): array
    {
        $allowed = ['SUM', 'AVG', 'MAX', 'MIN', 'COUNT'];
        $function = strtoupper($function);

        if (!in_array($function, $allowed, true)) {
            throw new \InvalidArgumentException("Unsupported aggregate: {$function}");
        }

        [$where, $params] = $this->buildWhereClause(skipSearch: true);
        $from = $this->buildFromClause();

        $sql = "SELECT {$function}({$column}) FROM {$from} {$where}";

        return [$sql, $this->withFrom($params)];
    }
    
    /**
     * Build DELETE SQL. Returns [sql, params].
     * Requires at least one WHERE condition.
     */
    public function toDeleteSql(): array
    {
        [$where, $params] = $this->buildWhereClause(skipSearch: true);

        if ($where === '') {
            throw new \RuntimeException('DELETE without WHERE is not allowed');
        }

        $sql = "DELETE FROM %i {$where}";

        return [$sql, $this->withTable($params)];
    }

    /**
     * Build UPDATE SQL with SET data. Returns [sql, params].
     * Params follow placeholder order: the table, then SET
     * values, then WHERE values. Null values produce
     * SET col = NULL (no placeholder).
     *
     * A table with updated_at has it written by every statement:
     * the caller's value, or the site's now when it names none
     * (AbstractRepository::updateStamp()). A write that must leave
     * the stamp where it is is a statement of its own that sets
     * updated_at = updated_at, as
     * CalendarEntryRepository::readdressToJobLead() does.
     */
    public function toUpdateSql(array $data): array
    {
        if (empty($data)) {
            throw new \InvalidArgumentException('UPDATE requires at least one column');
        }

        if (!array_key_exists('updated_at', $data)) {
            $stamp = $this->repo?->updateStamp();

            if ($stamp !== null) {
                $data['updated_at'] = $stamp;
            }
        }

        [$where, $whereParams] = $this->buildWhereClause(skipSearch: true);

        if ($where === '') {
            throw new \RuntimeException('UPDATE without WHERE is not allowed');
        }

        $setClauses = [];
        $setParams  = [];

        foreach ($data as $column => $value) {
            if ($value === null) {
                $setClauses[] = "`{$column}` = NULL";
            } else {
                $setClauses[] = "`{$column}` = %s";
                $setParams[]  = $value;
            }
        }

        $sql = "UPDATE %i SET " . implode(', ', $setClauses) . " {$where}";

        return [$sql, $this->withTable(array_merge($setParams, $whereParams))];
    }

    /* -- Reset ------------------------------------------------------------ */

    public function reset(): static
    {
        $this->filters    = [];
        $this->wheres     = [];
        $this->select     = null;
        $this->joins      = [];
        $this->joinTables = [];
        $this->sort       = null;
        $this->thenBy     = [];
        $this->limit      = null;
        $this->offset     = null;
        $this->orderedIds = [];
        return $this;
    }

    /* -- Internal builders ------------------------------------------------ */

    protected function resolveSelect(): string
    {
        if ($this->select !== null) {
            return $this->select;
        }
        return !empty($this->joins) ? 't.*' : '*';
    }

    /**
     * The FROM clause: the table as an %i identifier placeholder,
     * aliased t and followed by the JOINs when any are set. The
     * name is bound rather than written in so every statement the
     * builder returns carries a placeholder and a param, which is
     * what wpdb::prepare() needs; withFrom() supplies the params.
     */
    protected function buildFromClause(): string
    {
        if (empty($this->joins)) {
            return '%i';
        }

        return '%i AS t ' . implode(' ', $this->joins);
    }

    /**
     * Params for a statement built on buildFromClause(): the
     * table name, then each joined table, since FROM and its JOINs
     * precede every WHERE, LIMIT and OFFSET placeholder in the
     * text, then the rest in order.
     */
    protected function withFrom(array $params): array
    {
        return array_merge([$this->repo->getTable()], $this->joinTables, $params);
    }

    /**
     * Params for a DELETE or UPDATE, which names the table alone:
     * the table name first, then the rest in order.
     */
    protected function withTable(array $params): array
    {
        return array_merge([$this->repo->getTable()], $params);
    }

    /**
     * Build WHERE clause from raw wheres and Filter objects.
     * Returns [whereString, params].
     */
    protected function buildWhereClause(bool $skipSearch = false): array
    {
        $clauses = [];
        $params  = [];

        foreach ($this->wheres as $clause) {
            $clauses[] = $clause;
        }

        foreach ($this->filters as $filter) {
            if ($skipSearch && $filter->getName() === 'search') {
                continue;
            }
            $sql = $filter->toSql();
            $clauses[] = $sql['sql'];
            if ($sql['param'] !== null) {
                $params[] = $sql['param'];
            }
        }

        $where = empty($clauses)
            ? ''
            : 'WHERE ' . implode(' AND ', $clauses);

        return [$where, $params];
    }

    protected function buildStandardSql(): array
    {
        [$where, $params] = $this->buildWhereClause(skipSearch: true);

        $select  = $this->resolveSelect();
        $from    = $this->buildFromClause();
        // Each sort column is bound as %i like the tables, so the only
        // text here that is neither a placeholder nor a literal is the
        // ASC or DESC keyword SortCriteria chose.
        $sort     = $this->sort ?? SortCriteria::default();
        $order    = "%i {$sort->direction}";
        $params[] = $sort->field;

        foreach ($this->thenBy as $next) {
            $order   .= ", %i {$next->direction}";
            $params[] = $next->field;
        }

        $sql    = "SELECT {$select} FROM {$from} {$where} ORDER BY {$order}";
        $params = $this->withFrom($params);

        if ($this->limit !== null) {
            $sql     .= " LIMIT %d";
            $params[] = $this->limit;
        }

        if ($this->offset !== null) {
            $sql     .= " OFFSET %d";
            $params[] = $this->offset;
        }

        return [$sql, $params];
    }

    /**
     * SELECT with ordered IDs (search results). All IDs go
     * into the IN clause so WHERE filters (view mode) run
     * before pagination. SQL LIMIT/OFFSET handles paging.
     */
    protected function buildOrderedIdsSql(): array
    {
        $ids = $this->orderedIds;

        if (empty($ids)) {
            return ['', []];
        }

        $inPlaceholders    = implode(',', array_fill(0, count($ids), '%d'));
        $fieldPlaceholders = implode(',', array_fill(0, count($ids), '%d'));

        $rawClauses = array_merge($this->wheres, ["id IN ($inPlaceholders)"]);
        $params     = $this->withFrom($ids);

        $filterClauses = [];
        foreach ($this->filters as $filter) {
            if ($filter->getName() === 'search') continue;
            $sql = $filter->toSql();
            $filterClauses[] = $sql['sql'];
            if ($sql['param'] !== null) {
                $params[] = $sql['param'];
            }
        }

        $allClauses = array_merge($rawClauses, $filterClauses);
        $where      = 'WHERE ' . implode(' AND ', $allClauses);

        $params = array_merge($params, $ids);

        $select = $this->resolveSelect();
        $from   = $this->buildFromClause();

        $sql = "SELECT {$select} FROM {$from}
                $where
                ORDER BY FIELD(id, $fieldPlaceholders)";

        if ($this->limit !== null) {
            $sql     .= " LIMIT %d";
            $params[] = $this->limit;
        }

        if ($this->offset !== null) {
            $sql     .= " OFFSET %d";
            $params[] = $this->offset;
        }

        return [$sql, $params];
    }

    /**
     * COUNT for search queries. Uses all IDs without
     * pagination so the total matches the filtered set.
     */
    protected function buildOrderedIdsCountSql(): array
    {
        $ids = $this->orderedIds;

        if (empty($ids)) {
            return ['', []];
        }

        $inPlaceholders = implode(',', array_fill(0, count($ids), '%d'));

        $clauses = array_merge($this->wheres, ["id IN ($inPlaceholders)"]);
        $params  = $this->withFrom($ids);

        foreach ($this->filters as $filter) {
            if ($filter->getName() === 'search') continue;
            $sql = $filter->toSql();
            $clauses[] = $sql['sql'];
            if ($sql['param'] !== null) {
                $params[] = $sql['param'];
            }
        }

        $where = 'WHERE ' . implode(' AND ', $clauses);
        $from  = $this->buildFromClause();
        $sql   = "SELECT COUNT(*) FROM {$from} {$where}";

        return [$sql, $params];
    }
}
