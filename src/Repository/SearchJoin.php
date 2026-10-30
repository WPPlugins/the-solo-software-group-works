<?php
// src/Repository/SearchJoin.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

/**
 * One JOIN a search adds: the clause, which names the joined table
 * as %i, the table bound there, and the searchable columns it
 * brings under the clause's alias.
 *
 *     new SearchJoin('LEFT JOIN %i c ON c.id = t.client_id', $clients, ['c.title'])
 */
final class SearchJoin
{
    /**
     * @param string   $clause  JOIN clause naming its table as %i
     * @param string   $table   The joined table's full name
     * @param string[] $columns Searchable columns from that table
     */
    public function __construct(
        public readonly string $clause,
        public readonly string $table,
        public readonly array $columns,
    ) {}
}
