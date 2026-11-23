<?php
// src/Repository/ItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\NameMatch;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Items, the catalog of things sold (CRM_V2.md, section 12).
 *
 * A live item is one that is neither a draft nor in the trash, and
 * that is what a name is unique among, what the picker offers while
 * it is also active, and what the catalog hands to another app. The
 * list page reads through the base class; the reads here are the
 * ones a list does not make: is this name taken, which items match
 * what a person typed on a line, and when was each last put on a
 * document. The list's one sort no column holds, Last used, is
 * answered here too.
 */
final class ItemRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_items';
    protected ?string $modelClass = Item::class;

    /** The Items list's Last Used sort key. No column holds it: it is read off the lines. */
    public const SORT_LAST_USED = 'last_used';

    /** The two line tables an item is used on and a title is typed on. */
    private const INVOICE_LINES  = 'tssg_crm_invoice_line_items';
    private const PROPOSAL_LINES = 'tssg_crm_proposal_line_items';

    // -- The list's Last Used sort

    /**
     * The list page, as the base class reads it, with one sort of
     * its own. Last used is the newest line that names an item, on
     * two tables that are not this one, so the query builder's
     * one-column sort cannot write it. The order is worked out in
     * one read (idsByLastUsed()) and handed to the query as the ids
     * in that order, the path a search's ranking already takes, so
     * the view, the filters and the paging apply as on any sort.
     * With a search the two meet: the search's matches, in last-used
     * order.
     */
    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        if ($sort->field !== self::SORT_LAST_USED) {
            return parent::findPaginated($filters, $sort, $perPage, $page, $viewMode);
        }

        $filters = $filters->expand($this->modelClass);
        $query   = $this->query();

        $this->scopeForViewMode($query, $viewMode);

        $query->filters($filters)->paginate($perPage, $page);

        $ids = $this->idsByLastUsed($sort->direction);

        if ($filters->has('search')) {
            $found = array_flip($this->getSearchOrderedIds($filters->getValue('search'), null));
            $ids   = array_values(array_filter($ids, static fn(int $id): bool => isset($found[$id])));
        }

        $query->withOrderedIds($ids === [] ? [-1] : $ids);

        return $this->execute($query);
    }

    /**
     * Every item's id by when a line last named it, the newest first
     * or the oldest first, an item no line names after the used ones
     * going down and before them going up, and a name settling a
     * tie. Lines in the trash do not count, as lastUsedByItems()
     * reads them.
     *
     * @return int[]
     */
    private function idsByLastUsed(string $direction): array
    {
        $order = strtoupper($direction) === 'ASC'
            ? 'ORDER BY u.used_at ASC, i.name ASC'
            : 'ORDER BY u.used_at DESC, i.name ASC';

        $ids = $this->db->get_col(
            $this->db->prepare(
                "SELECT i.id
                 FROM %i i
                 LEFT JOIN (
                     SELECT l.library_item_id AS item_id, MAX(l.created_at) AS used_at
                     FROM (
                         SELECT library_item_id, created_at FROM %i
                         WHERE library_item_id IS NOT NULL AND deleted_at IS NULL
                         UNION ALL
                         SELECT library_item_id, created_at FROM %i
                         WHERE library_item_id IS NOT NULL AND deleted_at IS NULL
                     ) l
                     GROUP BY l.library_item_id
                 ) u ON u.item_id = i.id
                 {$order}",
                $this->table,
                $this->db->prefix . self::INVOICE_LINES,
                $this->db->prefix . self::PROPOSAL_LINES
            )
        );

        return array_map('intval', $ids ?: []);
    }

    // -- Names

    /**
     * The live item that carries a name, compared trimmed and
     * without case, leaving out the item asking.
     */
    public function findByName(string $name, ?int $exceptId = null): ?Item
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        $query = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->wherePrepared('LOWER(name) = %s', mb_strtolower($name, 'UTF-8'))
            ->limit(1);

        if ($exceptId !== null && $exceptId > 0) {
            $query->wherePrepared('id <> %d', $exceptId);
        }

        $rows = $this->execute($query);

        return ($rows[0] ?? null) instanceof Item ? $rows[0] : null;
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->findByName($name, $exceptId) !== null;
    }

    /**
     * What the Item field on a line offers for a term: live, active
     * items whose name or description holds it, a name that starts
     * with it first, then by name. With no term, the start of the
     * catalog, so the field shows something the moment it opens.
     * The two-key order needs raw SQL (the query builder sorts by
     * one column).
     *
     * @return Item[]
     */
    public function pickerRows(string $term, int $limit = 20): array
    {
        $term  = trim($term);
        $limit = max(1, min(50, $limit));

        if ($term === '') {
            $rows = $this->db->get_results(
                $this->db->prepare(
                    'SELECT * FROM %i
                     WHERE deleted_at IS NULL AND draft = 0 AND active = 1
                     ORDER BY name ASC
                     LIMIT %d',
                    $this->table,
                    $limit
                ),
                ARRAY_A
            );

            return array_map(static fn(array $row): Item => new Item($row), $rows ?: []);
        }

        $escaped = $this->db->esc_like($term);

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE deleted_at IS NULL AND draft = 0 AND active = 1
                   AND (name LIKE %s OR COALESCE(description, '') LIKE %s)
                 ORDER BY (name LIKE %s) DESC, name ASC
                 LIMIT %d",
                $this->table,
                '%' . $escaped . '%',
                '%' . $escaped . '%',
                $escaped . '%',
                $limit
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): Item => new Item($row), $rows ?: []);
    }

    /**
     * Every live item by name, active or not: the catalog as another
     * app reads it (Providers\CrmItems).
     *
     * @return Item[]
     */
    public function findLive(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->sortBy('name', 'ASC')
        );
    }

    /**
     * Token-scored lookup for the assistant, the preset repository's
     * arrangement: the term splits into word roots, each matches the
     * name or the description, and rows order by roots hit, then by
     * name. Live items only, inactive ones among them, since a
     * person may ask about one. Scored OR matching needs raw SQL.
     *
     * @return Item[]
     */
    public function searchForAi(string $term, int $limit = 5): array
    {
        $tokens = NameMatch::roots($term);
        if ($tokens === []) {
            return [];
        }

        $clauses = [];
        $likes   = [];
        foreach ($tokens as $token) {
            $like      = '%' . $this->db->esc_like($token) . '%';
            $clauses[] = "(name LIKE %s OR COALESCE(description, '') LIKE %s)";
            $likes[]   = $like;
            $likes[]   = $like;
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT * FROM %i
                 WHERE deleted_at IS NULL AND draft = 0
                   AND (' . implode(' OR ', $clauses) . ')
                 ORDER BY (' . implode(' + ', $clauses) . ') DESC, name ASC
                 LIMIT %d',
                ...array_merge([$this->table], $likes, $likes, [max(1, $limit)])
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): Item => new Item($row), $rows ?: []);
    }

    /**
     * When each item was last put on an invoice or a proposal: the
     * newest line that names it, on either. A preset's line is not a
     * use. An item no line names is absent.
     *
     * @param int[] $ids
     * @return array<int, string> item id => 'Y-m-d H:i:s'
     */
    public function lastUsedByItems(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $used         = [];

        foreach ([self::INVOICE_LINES, self::PROPOSAL_LINES] as $lines) {
            $rows = $this->db->get_results(
                $this->db->prepare(
                    "SELECT library_item_id AS item_id, MAX(created_at) AS used_at
                     FROM %i
                     WHERE library_item_id IN ({$placeholders}) AND deleted_at IS NULL
                     GROUP BY library_item_id",
                    $this->db->prefix . $lines,
                    ...$ids
                ),
                ARRAY_A
            );

            foreach ($rows ?: [] as $row) {
                $id = (int) $row['item_id'];
                if (!isset($used[$id]) || (string) $row['used_at'] > $used[$id]) {
                    $used[$id] = (string) $row['used_at'];
                }
            }
        }

        return $used;
    }

    /**
     * How many lines of invoices and proposals name an item, removed
     * lines among them, since a removed line can still be put back.
     * A preset's line is not counted: clearing the item from one
     * changes nothing anyone was sent.
     */
    public function linesNaming(int $id): int
    {
        if ($id <= 0) {
            return 0;
        }

        $count = 0;
        foreach ([self::INVOICE_LINES, self::PROPOSAL_LINES] as $lines) {
            $count += (int) $this->db->get_var(
                $this->db->prepare(
                    'SELECT COUNT(*) FROM %i WHERE library_item_id = %d',
                    $this->db->prefix . $lines,
                    $id
                )
            );
        }

        return $count;
    }

    // -- What is typed on lines (Service\ItemSuggestions)

    /**
     * The titles typed on invoice and proposal lines that no live
     * item is named for, the most typed first. A typed line is one
     * of kind text, so a late fee, a billable cost and a carried
     * balance count for nothing, and titles are compared trimmed and
     * without case, as an item's name is. A title longer than a name
     * may be is left out, since no item could take it. Each row is
     * the title as the comparison reads it and how many lines carry
     * it.
     *
     * The live names are taken out here and not in the statement: a
     * name can hide at most one title, so asking for that many rows
     * more always leaves the limit, and no text column of one table
     * is compared with another's. The two line tables read as one
     * need raw SQL.
     *
     * @return list<array{key: string, uses: int}>
     */
    public function typedTitles(int $minUses, int $limit): array
    {
        $limit = max(1, $limit);
        $named = array_flip($this->liveNameKeys());

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT LOWER(TRIM(l.title)) AS title_key, COUNT(*) AS uses
                 FROM (
                     SELECT title FROM %i WHERE line_kind = %s AND deleted_at IS NULL
                     UNION ALL
                     SELECT title FROM %i WHERE line_kind = %s AND deleted_at IS NULL
                 ) l
                 WHERE TRIM(l.title) <> '' AND CHAR_LENGTH(TRIM(l.title)) <= %d
                 GROUP BY title_key
                 HAVING uses >= %d
                 ORDER BY uses DESC, title_key ASC
                 LIMIT %d",
                $this->db->prefix . self::INVOICE_LINES,
                AbstractLineItem::KIND_TEXT,
                $this->db->prefix . self::PROPOSAL_LINES,
                AbstractLineItem::KIND_TEXT,
                Item::NAME_MAX,
                max(1, $minUses),
                $limit + count($named)
            ),
            ARRAY_A
        );

        $titles = [];
        foreach ($rows ?: [] as $row) {
            $key = (string) $row['title_key'];
            if (isset($named[$key])) {
                continue;
            }

            $titles[] = ['key' => $key, 'uses' => (int) $row['uses']];
            if (count($titles) === $limit) {
                break;
            }
        }

        return $titles;
    }

    /**
     * How the typed lines of the given titles read: one row for each
     * spelling, rate and taxable switch a title was typed with, and
     * how many lines carry that combination, the most common first.
     * A line's rate is its rate where it has quantity and rate on
     * and else its amount, the way saving a line as an item reads
     * one; a line with neither has none.
     *
     * @param string[] $keys titles as typedTitles() keys them
     * @return list<array{key: string, title: string, rate: ?string, taxable: bool, uses: int}>
     */
    public function typedTitleFigures(array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), static fn(string $key): bool => $key !== '')));
        if ($keys === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($keys), '%s'));
        $figures      = 'title, taxable,
                         CASE WHEN use_quantity_rate = 1 AND rate > 0 THEN rate
                              WHEN amount > 0 THEN amount
                              ELSE NULL END AS rate';

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT LOWER(TRIM(l.title)) AS title_key, TRIM(l.title) AS title,
                        l.rate AS rate, l.taxable AS taxable, COUNT(*) AS uses
                 FROM (
                     SELECT {$figures} FROM %i WHERE line_kind = %s AND deleted_at IS NULL
                     UNION ALL
                     SELECT {$figures} FROM %i WHERE line_kind = %s AND deleted_at IS NULL
                 ) l
                 WHERE LOWER(TRIM(l.title)) IN ({$placeholders})
                 GROUP BY title_key, title, l.rate, l.taxable
                 ORDER BY uses DESC, title ASC, l.rate DESC",
                $this->db->prefix . self::INVOICE_LINES,
                AbstractLineItem::KIND_TEXT,
                $this->db->prefix . self::PROPOSAL_LINES,
                AbstractLineItem::KIND_TEXT,
                ...$keys
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'key'     => (string) $row['title_key'],
            'title'   => (string) $row['title'],
            'rate'    => $row['rate'] === null ? null : (string) $row['rate'],
            'taxable' => (int) $row['taxable'] === 1,
            'uses'    => (int) $row['uses'],
        ], $rows ?: []);
    }

    /**
     * Every live item's name as a title is compared with one:
     * trimmed and lowercased.
     *
     * @return string[]
     */
    private function liveNameKeys(): array
    {
        $names = $this->db->get_col(
            $this->db->prepare(
                'SELECT LOWER(TRIM(name)) FROM %i WHERE deleted_at IS NULL AND draft = 0',
                $this->table
            )
        );

        return array_map('strval', $names ?: []);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['name', 'description', 'unit'],
            dateFields: ['created_at', 'updated_at'],
            defaultSortField: 'name',
            defaultSortDirection: 'ASC',
        );
    }
}
