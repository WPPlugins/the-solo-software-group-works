<?php
// src/Repository/SearchConfig.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

/**
 * Declarative search configuration for a repository.
 *
 * Defines searchable columns, JOIN structure, date fields
 * for sorting, and optional smart-match columns (email,
 * phone). Repos declare one of these via searchConfig()
 * and SearchQuery handles the rest.
 */
class SearchConfig
{
    /**
     * @param string[] $columns Searchable columns on the main table
     * @param SearchJoin[] $joins The JOINs a search adds, each with its searchable columns
     * @param string[] $expressions Computed SQL expressions to search (e.g., CONCAT)
     * @param string[] $dateFields Date-type fields for strtotime-based sorting
     * @param string $defaultSortField Sort field when no explicit sort provided
     * @param string $defaultSortDirection Sort direction when no explicit sort provided
     * @param ?string $emailColumn Column for email exact-match detection
     * @param ?string $phoneColumn Column for phone digit-match detection
     * @param bool $includeDeleted Skip deleted_at filter in search() mode
     * @param string[] $encodedColumns Search targets WordPress stores
     *        with &, < and > as entities (wp_users.display_name). Each
     *        also matches the term encoded the same way.
     */
    public function __construct(
        public readonly array $columns,
        public readonly array $joins = [],
        public readonly array $expressions = [],
        public readonly array $dateFields = ['created_at', 'updated_at'],
        public readonly string $defaultSortField = 'created_at',
        public readonly string $defaultSortDirection = 'DESC',
        public readonly ?string $emailColumn = null,
        public readonly ?string $phoneColumn = null,
        public readonly bool $includeDeleted = false,
        public readonly array $encodedColumns = [],
    ) {}

    /**
     * Whether this config uses JOINs (affects table aliasing).
     */
    public function hasJoins(): bool
    {
        return !empty($this->joins);
    }

    /**
     * All searchable column references for WHERE LIKE clauses.
     * Own columns get 't.' prefix when JOINs are present.
     * Joined columns keep their explicit alias. Expressions
     * pass through as-is.
     *
     * @return string[]
     */
    public function allSearchTargets(): array
    {
        $prefix  = $this->hasJoins() ? 't.' : '';
        $targets = [];

        foreach ($this->columns as $col) {
            $targets[] = $prefix . $col;
        }

        foreach ($this->joins as $join) {
            foreach ($join->columns as $col) {
                $targets[] = $col;
            }
        }

        foreach ($this->expressions as $expr) {
            $targets[] = $expr;
        }

        return $targets;
    }

    /**
     * Alias map for joined columns in SELECT.
     * Dots replaced with underscores, prefixed with underscore.
     *
     * @return array<string, string> e.g. ['c.title' => '_c_title']
     */
    public function joinColumnAliases(): array
    {
        $aliases = [];

        foreach ($this->joins as $join) {
            foreach ($join->columns as $col) {
                $aliases[$col] = '_' . str_replace('.', '_', $col);
            }
        }

        return $aliases;
    }
}
