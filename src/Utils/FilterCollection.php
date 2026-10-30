<?php
// src/Utils/FilterCollection.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Collection of Filter objects.
 *
 * Manages multiple filters and provides methods to build SQL WHERE clauses.
 */
class FilterCollection
{
    /** @var Filter[] */
    protected array $filters = [];

    /**
     * Add a Filter object to the collection.
     *
     * @param Filter $filter The filter to add
     * @return self For method chaining
     */
    public function add(Filter $filter): self
    {
        $this->filters[$filter->getName()] = $filter;
        return $this;
    }

    /**
     * Add a filter from raw values (convenience method).
     *
     * @param string $name Column name
     * @param mixed $value Filter value
     * @param string $operator SQL operator (defaults to '=')
     * @return self For method chaining
     */
    public function addRaw(string $name, mixed $value, string $operator = '='): self
    {
        if ($value !== null && $value !== '') {
            // Create unique key using count
            $key = $name . '_' . count($this->filters);

            $this->filters[$key] = new Filter($name, $value, $operator);
        }
        return $this;
    }

    /**
     * Get a filter by name.
     *
     * @param string $name Filter name
     * @return Filter|null The filter or null if not found
     */
    public function get(string $name): ?Filter
    {
        return $this->filters[$name] ?? null;
    }

    /**
     * Get the value of a filter.
     *
     * @param string $name Filter name
     * @param mixed $default Default value if filter doesn't exist
     * @return mixed The filter value or default
     */
    public function getValue(string $name, mixed $default = null): mixed
    {
        foreach ($this->filters as $filter) {
            if ($filter->getName() === $name) {
                return $filter->getValue();
            }
        }
        return $default;
    }

    /**
     * Check if a filter exists and has a value.
     *
     * @param string $name Filter name
     * @return bool True if filter exists
     */
    public function has(string $name): bool
    {
        foreach ($this->filters as $filter) {
            if ($filter->getName() === $name) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove every filter carrying a name.
     *
     * add() keys a filter by its name, but addRaw() and expand()
     * key it name_N, so the match is on the filter's own name, the
     * same way getValue() and has() find one.
     *
     * @param string $name Filter name
     */
    public function remove(string $name): void
    {
        foreach ($this->filters as $key => $filter) {
            if ($filter->getName() === $name) {
                unset($this->filters[$key]);
            }
        }
    }

    /**
     * Get all filters.
     *
     * @return Filter[] Array of Filter objects
     */
    public function all(): array
    {
        return $this->filters;
    }

    /**
     * Get count of filters.
     *
     * @return int Number of filters
     */
    public function count(): int
    {
        return count($this->filters);
    }

    /**
     * Check if collection is empty.
     *
     * @return bool True if no filters
     */
    public function isEmpty(): bool
    {
        return empty($this->filters);
    }

    /**
     * Build SQL WHERE clauses from all filters.
     *
     * Returns ['where' => string, 'params' => array]
     *
     * Example:
     *   $collection->add(new Filter('status', 'active'));
     *   $collection->add(new Filter('type', 'residential'));
     *   $sql = $collection->toSql();
     *   // ['where' => '`status` = %s AND `type` = %s', 'params' => ['active', 'residential']]
     */
    public function toSql(): array
    {
        if ($this->isEmpty()) {
            return ['where' => '', 'params' => []];
        }

        $clauses = [];
        $params = [];

        foreach ($this->filters as $filter) {
            $sql = $filter->toSql();
            $clauses[] = $sql['sql'];

            if ($sql['param'] !== null) {
                $params[] = $sql['param'];
            }
        }

        $where = implode(' AND ', $clauses);

        return ['where' => $where, 'params' => $params];
    }

    /**
     * Expand special filters into actual filters.
     * Called automatically before sending to repository.
     *
     * Expansions:
     *
     *   `*_range` -> two filters (>= start, <= end) via
     *     model::getDateRangeValues()
     *
     *   `has_<column>` -> presence check on `<column>`:
     *     value '1' becomes Filter(<column>, null, 'IS NOT EMPTY')
     *     which emits "(<column> IS NOT NULL AND <column> != '')"
     *     value '0' becomes Filter(<column>, null, 'IS EMPTY')
     *     which emits "(<column> IS NULL OR <column> = '')"
     *     The synthetic has_* filter is then dropped.
     *
     * @param string $modelClass Model class (to get expansion logic)
     * @return self New collection with expanded filters
     */
    public function expand(string $modelClass): self
    {
        $expanded = new self();

        foreach ($this->filters as $key => $filter) {
            $name = $filter->getName();

            // Date range filters: foo_range -> foo >= start AND foo <= end
            if (str_ends_with($name, '_range')) {
                $baseName = str_replace('_range', '', $name);
                $range = $filter->getValue();

                // Get date values from model
                if (method_exists($modelClass, 'getDateRangeValues')) {
                    $dates = $modelClass::getDateRangeValues($range);

                    if ($dates) {
                        $expanded->addRaw($baseName, $dates[0], '>=');
                        $expanded->addRaw($baseName, $dates[1], '<=');
                        continue; // Don't add the _range filter itself
                    }
                }
            }

            // Reachability presence filters: has_<column> -> presence operator
            if (str_starts_with($name, 'has_')) {
                $value  = (string) $filter->getValue();
                $column = substr($name, 4);

                if ($column !== '') {
                    if ($value === '1') {
                        $uniqueKey = $column . '_present_' . count($expanded->filters);
                        $expanded->filters[$uniqueKey] =
                            new Filter($column, null, 'IS NOT EMPTY');
                    } elseif ($value === '0') {
                        $uniqueKey = $column . '_absent_' . count($expanded->filters);
                        $expanded->filters[$uniqueKey] =
                            new Filter($column, null, 'IS EMPTY');
                    }
                }
                continue; // Drop the synthetic has_* filter itself
            }

            $expanded->filters[$key] = $filter;
        }

        return $expanded;
    }

    /**
     * Create FilterCollection from GET parameters.
     *
     * @param array $filterMap Maps filter names to GET param names
     *                         Example: ['status' => 'status', 'search' => 's']
     * @return self New FilterCollection instance
     */
    public static function fromGlobals(array $filterMap): self
    {
        $collection = new self();

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query parameters on a capability-gated admin page
        foreach ($filterMap as $filterKey => $paramName) {
            if (!isset($_GET[$paramName]) || $_GET[$paramName] === '') {
                continue;
            }

            $value = map_deep(wp_unslash($_GET[$paramName]), 'sanitize_text_field');

            $collection->addRaw($filterKey, $value);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $collection;
    }

    /**
     * Create FilterCollection from POST parameters.
     *
     * @param array $post POST data array
     * @param array $filterMap Maps filter names to POST param names
     * @return self New FilterCollection instance
     */
    public static function fromPost(array $post, array $filterMap): self
    {
        $collection = new self();

        // Extract from filter map
        foreach ($filterMap as $filterKey => $paramName) {
            if (isset($post[$paramName]) && $post[$paramName] !== '') {
                $collection->addRaw($filterKey, $post[$paramName]);
            }
        }

        return $collection;
    }
}
