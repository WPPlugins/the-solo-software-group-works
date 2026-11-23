<?php
// src/Repository/ImportLinkRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ImportLink;

/**
 * The record of a move (MOVE.md, The record), one row to a source,
 * a list and a folded name, which the table's unique index also
 * guarantees. No draft and no trash: a row is never removed, and a
 * record deleted for good takes only its name out of its row.
 */
final class ImportLinkRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_import_links';
    protected ?string $modelClass = ImportLink::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    public function findByKey(string $source, string $list, string $key): ?ImportLink
    {
        $rows = $this->execute(
            $this->query()
                ->filter('source', $source)
                ->filter('list', $list)
                ->filter('external_key', $key)
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof ImportLink ? $rows[0] : null;
    }

    /**
     * The rows a run last touched in one list, oldest first.
     *
     * @return ImportLink[]
     */
    public function findOfRun(string $runToken, string $list): array
    {
        if ($runToken === '') {
            return [];
        }

        return $this->execute(
            $this->query()
                ->filter('run_token', $runToken)
                ->filter('list', $list)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * Every row of a list, oldest first, for the card that reads what
     * an earlier one carried.
     *
     * @return ImportLink[]
     */
    public function findOfList(string $source, string $list): array
    {
        return $this->execute(
            $this->query()
                ->filter('source', $source)
                ->filter('list', $list)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The rows that name one record, a row left out for it among them.
     *
     * @return ImportLink[]
     */
    public function findForTarget(string $targetType, int $targetId): array
    {
        return $this->execute(
            $this->query()
                ->filter('target_type', $targetType)
                ->filter('target_id', $targetId)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The token of the run that last touched a list, '' when nothing
     * of the list was ever brought in.
     */
    public function latestRun(string $source, string $list): string
    {
        $token = $this->db->get_var($this->db->prepare(
            'SELECT run_token FROM %i
             WHERE source = %s AND `list` = %s AND run_token IS NOT NULL
             ORDER BY updated_at DESC, id DESC LIMIT 1',
            $this->table,
            $source,
            $list
        ));

        return (string) ($token ?? '');
    }

    /**
     * How many rows each list of a source holds by outcome, and when
     * the list was last touched. GROUP BY, so the statement is written
     * here.
     *
     * @return array<string, array{created: int, linked: int, left: int, last: string}>
     */
    public function countsBySource(string $source): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            'SELECT `list`, outcome, COUNT(*) AS held, MAX(updated_at) AS latest
             FROM %i WHERE source = %s GROUP BY `list`, outcome',
            $this->table,
            $source
        ), ARRAY_A);

        $counts = [];
        foreach ((array) $rows as $row) {
            $list    = (string) $row['list'];
            $outcome = (string) $row['outcome'];

            $counts[$list] ??= ['created' => 0, 'linked' => 0, 'left' => 0, 'last' => ''];

            if (isset($counts[$list][$outcome])) {
                $counts[$list][$outcome] = (int) $row['held'];
            }
            if ((string) $row['latest'] > $counts[$list]['last']) {
                $counts[$list]['last'] = (string) $row['latest'];
            }
        }

        return $counts;
    }

    /**
     * Take a record's name out of every row that names it, keeping
     * the key, once the record is deleted for good: no client's name
     * outlives the client. The number of rows changed.
     *
     * The stamp is left where it is, so the statement is written
     * here (QueryBuilder::toUpdateSql()). A row's updated_at is when
     * a run last touched it: latestRun() and the day a card's
     * standing line gives are read from it, and a deletion is no
     * run. Stamped, the row of a record deleted today made a run of
     * last month the list's latest.
     */
    public function forgetTarget(string $targetType, int $targetId): int
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET external_name = %s, updated_at = updated_at
             WHERE target_type = %s AND target_id = %d AND external_name <> %s',
            $this->table,
            '',
            $targetType,
            $targetId,
            ''
        ));
    }
}
