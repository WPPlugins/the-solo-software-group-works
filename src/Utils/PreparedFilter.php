<?php
// src/Utils/PreparedFilter.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * A filter whose WHERE fragment arrives already prepared.
 *
 * FilterCollection carries one param per filter, which suits a
 * column compared with a value. A row scope needs several params
 * and subqueries whose tables are bound as %i, so the repository
 * that owns the predicate runs it through wpdb::prepare() when it
 * builds this, and the fragment rides the collection with no
 * param of its own. The same precedent as
 * QueryBuilder::wherePrepared().
 *
 * The finished statement goes through prepare() again, so the
 * fragment must hold no literal %: ints and backticked table
 * names only.
 *
 * Example:
 *   new PreparedFilter('assignee_scope', $wpdb->prepare('assigned_user_id = %d', 7))
 *     -> ['sql' => '(assigned_user_id = 7)', 'param' => null]
 */
final class PreparedFilter extends Filter
{
    private string $preparedSql;

    /**
     * @param string $name        Filter key, so a second add() replaces the first
     * @param string $preparedSql A fragment wpdb::prepare() has already bound
     */
    public function __construct(string $name, string $preparedSql)
    {
        parent::__construct($name, null);

        $this->preparedSql = $preparedSql;
    }

    public function toSql(): array
    {
        return [
            'sql'   => '(' . $this->preparedSql . ')',
            'param' => null,
        ];
    }
}
