<?php
// src/Repository/AbstractRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Database\Tables;
use TSSG\Works\Database\Tables\AbstractTable;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Utils\FilterCollection;
use wpdb;
use TSSG\Works\Utils\Log;

/**
 * Abstract Repository: default CRUD and query operations.
 *
 * Provides find, create, update, soft/hard delete, restore,
 * paginated list queries, aggregate helpers, token lookups,
 * reference number generation, and STI type scoping.
 *
 * Custom queries belong in concrete repositories.
 */
abstract class AbstractRepository
{
    protected string $table;
    protected ?string $modelClass = null;
    protected string $primaryKey = 'id';
    protected wpdb $db;

    public function __construct()
    {
        global $wpdb;
        $this->db = $wpdb;
        $this->table = $wpdb->prefix . $this->table;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * Expose wpdb for QueryBuilder's wherePrepared().
     */
    public function getDb(): wpdb
    {
        return $this->db;
    }

    /* -- Column cache ----------------------------------------------------- */

    /** @var array<string, string[]> */
    private static array $columnCache = [];

    protected function tableColumns(): array
    {
        if (isset(self::$columnCache[$this->table])) {
            return self::$columnCache[$this->table];
        }

        $cols = $this->db->get_col(
            $this->db->prepare('SHOW COLUMNS FROM %i', $this->table)
        );

        return self::$columnCache[$this->table] = $cols ?: [];
    }

    /**
     * Drop keys that don't match real columns. Fail-open when
     * schema can't be read so wpdb gives a descriptive error.
     */
    protected function filterToColumns(array $data): array
    {
        $cols = $this->tableColumns();
        if (!$cols) {
            return $data;
        }
        return array_intersect_key($data, array_flip($cols));
    }
    
    /**
     * Clean a model data array for INSERT or UPDATE.
     * Strips primary key, immutable fields on update,
     * GENERATED columns, and non-existent columns.
     */
    protected function prepareForPersist(array $data, bool $isUpdate): array
    {
        unset($data['id']);

        if ($isUpdate) {
            unset($data['created_at']);
        }

        if ($this->modelClass) {
            foreach ($this->modelClass::persistExclude() as $key) {
                unset($data[$key]);
            }
        }

        return $this->filterToColumns($data);
    }

    /* -- Query builder ---------------------------------------------------- */

    public function query(): QueryBuilder
    {
        return new QueryBuilder($this);
    }

    /* -- STI type scoping ------------------------------------------------- */

    /**
     * Add a type filter when the model declares a non-empty TYPE
     * constant. Applied in find() and findOneBy() to prevent
     * cross-type loading on STI tables. No-op for non-STI models.
     */
    protected function applyTypeScope(QueryBuilder $query): void
    {
        $type = defined($this->modelClass . '::TYPE')
            ? $this->modelClass::TYPE
            : '';

        if ($type !== '') {
            $query->filter('type', $type);
        }
    }

    /* -- Hydration -------------------------------------------------------- */

    /**
     * Instantiate a model from a raw DB row. STI abstract repos
     * override this to use their fromRow() factory for correct
     * subclass instantiation.
     */
    protected function hydrateRow(array $row): AbstractModel
    {
        return new $this->modelClass($row);
    }

    /* -- CRUD ------------------------------------------------------------- */

    /**
     * Find by primary key. Type-scoped for STI models.
     */
    public function find(int $id): ?AbstractModel
    {
        $query = $this->query()
            ->filter('id', $id)
            ->limit(1);

        $this->applyTypeScope($query);

        [$sql, $params] = $query->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * Find a single record by any column. Type-scoped for STI.
     *
     * @param string $column Column to filter on
     * @param mixed $value Value to match
     * @param bool $includeDeleted When true, skips excludeDeleted()
     */
    public function findOneBy(string $column, mixed $value, bool $includeDeleted = false): ?AbstractModel
    {
        $query = $this->query()
            ->filter($column, $value)
            ->limit(1);

        $this->applyTypeScope($query);

        if (!$includeDeleted && $this->schemaHasColumn('deleted_at')) {
            $query->excludeDeleted();
        }

        [$sql, $params] = $query->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * Find raw DB row by primary key (no model instantiation).
     */
    public function findRaw(int $id): ?array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE %i = %d LIMIT 1",
                $this->table,
                $this->primaryKey,
                $id
            ),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * Find by primary key with no type scope, hydrating the
     * correct concrete model. STI repos resolve the true
     * subclass via their fromRow factory; plain repos use the
     * repo's model class. Includes soft-deleted rows so list
     * operations can act on trashed records.
     *
     * Unified lists declare one entry model but their shared
     * table holds several subtypes; this resolves any of them.
     */
    public function findAny(int $id): ?AbstractModel
    {
        $row = $this->findRaw($id);
        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * All non-deleted, non-draft records. Each scope is applied
     * only where the schema declares the column it reads, so a
     * table without soft deletes or drafts is not filtered on a
     * column that does not exist.
     */
    public function all(): array
    {
        $query = $this->query();

        if ($this->schemaHasColumn('deleted_at')) {
            $query->excludeDeleted();
        }

        if ($this->schemaHasColumn('draft')) {
            $query->excludeDrafts();
        }

        return $this->execute($query);
    }

    public function create(AbstractModel $model): bool
    {
        $data   = $this->prepareForPersist($model->toArray(), false);
        $result = $this->db->insert($this->table, $data);

        if ($result === false) {
            Log::debug('[AbstractRepository::create] FAILED: ' . $this->db->last_error);
            return false;
        }

        $model->id = $this->db->insert_id;
        return true;
    }

    /**
     * Write the columns that moved since the model was loaded, never
     * the whole row: two requests that each change one field of a
     * record both land, where a whole-row write let the later one put
     * the earlier one's field back (AbstractModel::changedColumns()).
     *
     * updated_at rides every write. Left out of the statement, MySQL
     * stamps the column itself (ON UPDATE CURRENT_TIMESTAMP), on the
     * database server's clock and not the site's.
     */
    public function update(AbstractModel $model): bool
    {
        $row  = $this->prepareForPersist($model->toArray(), true);
        $data = $model->changedColumns($row);

        if (array_key_exists('updated_at', $row)) {
            $data['updated_at'] = $row['updated_at'];
        }

        if ($data === []) {
            return true;
        }

        $result = $this->db->update($this->table, $data, ['id' => $model->id]);

        if ($result === false) {
            Log::debug('[AbstractRepository::update] FAILED: ' . $this->db->last_error);
            return false;
        }

        return true;
    }

    /**
     * Soft delete: set deleted_at and updated_at.
     */
    public function softDelete(int $id): bool
    {
        $now = current_time('mysql');

        [$sql, $params] = $this->query()
            ->filter($this->primaryKey, $id)
            ->where('deleted_at IS NULL')
            ->toUpdateSql(['deleted_at' => $now, 'updated_at' => $now]);

        $result = $this->db->query($this->db->prepare($sql, $params));

        return $result !== false;
    }

    /**
     * Restore a soft-deleted record.
     */
    public function restore(int $id): bool
    {
        [$sql, $params] = $this->query()
            ->filter($this->primaryKey, $id)
            ->where('deleted_at IS NOT NULL')
            ->toUpdateSql([
                'deleted_at'  => null,
                'updated_at'  => current_time('mysql'),
            ]);

        $result = $this->db->query($this->db->prepare($sql, $params));

        return $result !== false && $result > 0;
    }

    /**
     * Permanent delete. Orphaned queue entries self-clean via
     * ProcessMessageQueue's subject existence check.
     */
    public function hardDelete(int $id): bool
    {
        $result = $this->db->delete($this->table, ['id' => $id]);
        return $result !== false;
    }
    
    /**
     * Find by primary key or throw. Use when the record
     * must exist (e.g., handler resolved an ID from POST).
     *
     * @throws \RuntimeException When record is not found
     */
    public function get(int $id): AbstractModel
    {
        $model = $this->find($id);

        if ($model === null) {
            throw new \RuntimeException(
                static::class . "::get({$id}) -- record not found"
            );
        }

        return $model;
    }

    /**
     * Batch load by primary key. Returns hydrated models
     * in no guaranteed order. Used for N+1 cache priming.
     *
     * @param int[] $ids
     * @return AbstractModel[]
     */
    public function findByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn($id) => $id > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        return $this->execute(
            $this->query()->where(
                $this->db->prepare("id IN ({$placeholders})", ...$ids)
            )
        );
    }

    /**
     * How many rows the table holds and when one last changed, as one
     * string: what a report read from this table turns its cache over
     * on (REPORTS.md, Caching and the data version). A row added,
     * changed or removed moves it. For a table with updated_at.
     */
    public function changeStamp(): string
    {
        $row = $this->db->get_row(
            $this->db->prepare('SELECT COUNT(*) AS held, COALESCE(MAX(updated_at), %s) AS latest FROM %i', '', $this->table),
            ARRAY_A
        );

        return (int) ($row['held'] ?? 0) . '@' . (string) ($row['latest'] ?? '');
    }

    /* -- Write execution -------------------------------------------------- */

    /**
     * Execute a DELETE query built by QueryBuilder.
     *
     * @return int Affected row count (0 on error)
     */
    protected function executeDelete(QueryBuilder $query): int
    {
        [$sql, $params] = $query->toDeleteSql();

        $result = $this->db->query($this->db->prepare($sql, $params));

        return $result !== false ? (int) $result : 0;
    }

    /**
     * Execute an UPDATE query built by QueryBuilder.
     *
     * @return int Affected row count (0 on error)
     */
    protected function executeUpdate(QueryBuilder $query, array $data): int
    {
        [$sql, $params] = $query->toUpdateSql($data);

        $result = $this->db->query($this->db->prepare($sql, $params));

        return $result !== false ? (int) $result : 0;
    }

    /* -- Token / reference lookups ---------------------------------------- */

    /**
     * Find a record by its public_token column. Trim and
     * empty-guard adopted from the most defensive implementation.
     */
    public function findByToken(string $token): ?AbstractModel
    {
        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }
        return $this->findOneBy('public_token', $token);
    }

    /**
     * Next sequential reference number for a prefix pattern.
     * Queries MAX(CAST(SUBSTRING(...))) which is not expressible
     * via QueryBuilder, so raw SQL is justified.
     *
     * @param string $prefix e.g. 'INV', 'QUO', 'PROJ'
     */
    public function nextReferenceNumber(string $prefix): int
    {
        $pattern = $prefix . '-%';

        $max = $this->db->get_var(
            $this->db->prepare(
                "SELECT MAX(
                    CAST(SUBSTRING(reference_number, %d) AS UNSIGNED)
                 )
                 FROM %i
                 WHERE reference_number LIKE %s",
                strlen($prefix) + 2,
                $this->table,
                $pattern
            )
        );

        return ((int) $max) + 1;
    }

    /* -- Pagination ------------------------------------------------------- */

    /**
     * View mode scoping for paginated queries. Override in repos
     * that lack draft or deleted_at columns.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        match ($viewMode) {
            'drafts' => $query->excludeDeleted()->where('draft = 1'),
            'trash'  => $query->excludeDrafts()->where('deleted_at IS NOT NULL'),
            default  => $query->excludeDeleted()->excludeDrafts(),
        };
    }

    /**
     * Find paginated records. Called by Paginator.
     */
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

        $this->scopeForViewMode($query, $viewMode);

        $query->filters($filters)
              ->sort($sort)
              ->paginate($perPage, $page);

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), $sort
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->execute($query);
    }

    /**
     * Count records matching filters. Called by Paginator.
     */
    public function countFiltered(
        FilterCollection $filters,
        string $viewMode = 'default'
    ): int {
        $filters = $filters->expand($this->modelClass);
        $query = $this->query();

        $this->scopeForViewMode($query, $viewMode);

        $query->filters($filters);

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), null
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->executeCount($query);
    }

    /* -- Execution -------------------------------------------------------- */

    /**
     * Execute a query builder and return hydrated models.
     */
    public function execute(QueryBuilder $query): array
    {
        [$sql, $params] = $query->toSelectSql();

        if ($sql === '') {
            return [];
        }

        $rows = $this->db->get_results($this->db->prepare($sql, $params), ARRAY_A);

        if ($rows === null) {
            return [];
        }

        return array_map(fn($row) => $this->hydrateRow($row), $rows);
    }

    /**
     * Execute a query builder and return count.
     */
    public function executeCount(QueryBuilder $query): int
    {
        [$sql, $params] = $query->toCountSql();

        if ($sql === '') {
            return 0;
        }

        return (int) $this->db->get_var($this->db->prepare($sql, $params));
    }

    /**
     * Execute an aggregate function against a query.
     * Returns the raw DB value; callers cast as needed.
     */
    protected function aggregate(QueryBuilder $query, string $function, string $column): mixed
    {
        [$sql, $params] = $query->toAggregateSql($function, $column);

        return $this->db->get_var($this->db->prepare($sql, $params));
    }

    /* -- Schema capabilities ---------------------------------------------- */

    /** Resolved Table classes, keyed by prefixed table name. */
    private static array $tableClasses = [];

    /**
     * The Table class declaring this repo's schema, resolved
     * through the registry by table name. Null when the table
     * is not registered.
     */
    protected function tableClass(): ?string
    {
        if (!array_key_exists($this->table, self::$tableClasses)) {
            self::$tableClasses[$this->table] = $this->resolveTableClass();
        }

        return self::$tableClasses[$this->table];
    }

    private function resolveTableClass(): ?string
    {
        foreach (Tables::all() as $class) {
            if ($class::tableName() === $this->table) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Whether this repo's declared table schema defines a
     * column. False when the table is unregistered, so callers
     * fail toward skipping optional work.
     */
    protected function schemaHasColumn(string $column): bool
    {
        $class = $this->tableClass();

        return $class !== null && $class::hasColumn($column);
    }

    /**
     * The stamp an UPDATE of this table writes to updated_at when its
     * caller names none, or null when the table has no such column:
     * the site's clock, as save() writes it. A statement that leaves
     * the column out has MySQL stamp it (ON UPDATE CURRENT_TIMESTAMP)
     * on the database server's clock, hours from the site's on most
     * hosts, so the edit page reads "Last saved 7h ago" and a walk
     * that pages by updated_at can step over the row.
     */
    public function updateStamp(): ?string
    {
        return $this->schemaHasColumn('updated_at') ? current_time('mysql') : null;
    }

    /**
     * The requested sort when its field is a column the declared
     * schema carries, otherwise the default. The field already
     * passed SortCriteria's alphabet; this catches a real-looking
     * name that is not on this table, which MySQL would reject at
     * query time. A repo with no registered table class keeps the
     * request as given.
     */
    protected function declaredSort(SortCriteria $sort): SortCriteria
    {
        if ($this->tableClass() === null || $this->schemaHasColumn($sort->field)) {
            return $sort;
        }

        return SortCriteria::default();
    }

    /* -- Cleanup queries -------------------------------------------------- */

    /**
     * IDs of abandoned drafts older than a cutoff date.
     * No-op when the declared schema has no draft column.
     */
    public function findDraftIdsBefore(string $cutoff): array
    {
        if (!$this->schemaHasColumn('draft')) {
            return [];
        }

        [$sql, $params] = $this->query()
            ->select('id')
            ->filter('draft', 1)
            ->filter('created_at', $cutoff, '<')
            ->toSelectSql();

        return array_map(
            'intval',
            $this->db->get_col($this->db->prepare($sql, $params))
        );
    }

    /**
     * IDs of soft-deleted records older than a cutoff date.
     * No-op when the declared schema has no deleted_at column.
     */
    public function findSoftDeletedIdsBefore(string $cutoff): array
    {
        if (!$this->schemaHasColumn('deleted_at')) {
            return [];
        }

        [$sql, $params] = $this->query()
            ->select('id')
            ->where('deleted_at IS NOT NULL')
            ->filter('deleted_at', $cutoff, '<')
            ->toSelectSql();

        return array_map(
            'intval',
            $this->db->get_col($this->db->prepare($sql, $params))
        );
    }

    /* -- Search support --------------------------------------------------- */

    private ?SearchQuery $searchQueryInstance = null;

    /**
     * Override in repos with searchable columns.
     * Returns null for repos without search.
     */
    protected function searchConfig(): ?SearchConfig
    {
        return null;
    }

    /**
     * Lazy-built SearchQuery from the repo's config.
     */
    protected function searchQuery(): ?SearchQuery
    {
        if ($this->searchQueryInstance === null) {
            $config = $this->searchConfig();
            if ($config !== null) {
                $this->searchQueryInstance = new SearchQuery($this, $config);
            }
        }
        return $this->searchQueryInstance;
    }

    /**
     * Get ordered IDs for search results with optional sort.
     * Delegates to SearchQuery when config is declared.
     */
    protected function getSearchOrderedIds(
        string $searchTerm,
        ?SortCriteria $sort = null
    ): array {
        $sq = $this->searchQuery();
        return $sq ? $sq->orderedIds($searchTerm, $sort) : [];
    }

    /**
     * Search records excluding soft-deleted.
     * Delegates to SearchQuery when config is declared.
     *
     * @return AbstractModel[]
     */
    public function search(string $term): array
    {
        $sq = $this->searchQuery();
        return $sq ? $sq->search($term) : [];
    }
}
