<?php
// src/Repository/CalendarEntryRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\CalendarSequenceTable;
use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Crm\Database\Tables\JobTable;
use TSSG\Works\Crm\Database\Tables\ServiceVisitTable;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Utils\Log;

/**
 * Calendar entry repository.
 *
 * Reconciler plumbing (stored keys per subject, sequence lookups,
 * the batch upsert, deletes by id, subject and parent, the subjects
 * a parent's delete left behind, and the sequence floors a uid keeps
 * in CalendarSequenceTable once its rows are dropped), the
 * ReconcileCalendar sweeps
 * (orphans, keyset pages over a subject table, the dated
 * re-declare), and the read side CalendarService asks: a window's
 * rows, its counts, the needs-log count, one visible row and the
 * rows a booking could collide with, every one behind the parent
 * guard. Scoping is an argument to the read
 * side and never part of find() (Part 5).
 *
 * Every statement is hand-written and prepare()d at the line that
 * runs it, with the tables and any column named at run time bound
 * as %i in placeholder order. The sweeps read the subject's own
 * table, passed in by the reconciler from the subject's repository.
 * The parent guard is the one place this class names another
 * module's tables: the jobs and clients every entry points at.
 *
 * The table has no deleted_at or draft columns, so the default
 * view-mode scoping does not apply.
 */
final class CalendarEntryRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_calendar_entries';
    protected ?string $modelClass = CalendarEntry::class;

    /** Entry columns a subject's parent can be matched on. */
    private const PARENT_COLUMNS = ['job_id', 'client_id'];

    /** The scopes the read side answers; see statement(). */
    private const READ_SCOPES = ['all', 'mine', 'lead', 'own', 'unassigned', 'user'];

    /**
     * What statement() builds: rows (oldest first, or latest first),
     * a count, per-day counts, the needs-log count, the live-visit
     * count, one row.
     */
    private const SHAPE_ROWS   = 'rows';
    private const SHAPE_LATEST = 'latest';
    private const SHAPE_COUNT  = 'count';
    private const SHAPE_DAYS   = 'days';
    private const SHAPE_NEEDS  = 'needs';
    private const SHAPE_VISITS = 'visits';
    private const SHAPE_ONE    = 'one';

    /** The visit statuses the team line counts: done or still to do. */
    private const LIVE_VISIT_STATUSES = ['scheduled', 'completed'];

    // -- Reconciler

    /**
     * The rows a subject holds now, keyed by entry_key. Only what
     * the diff needs: the id to delete by, and the uid, sequence
     * and fingerprint to decide whether a row is rewritten and
     * with which sequence.
     *
     * @return array<string, array{id: int, uid: string, sequence: int, fingerprint: string}>
     */
    public function findKeysForSubject(string $model, int $id): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT id, entry_key, uid, sequence, fingerprint
                 FROM %i
                 WHERE subject_model = %s
                   AND subject_id = %d',
                $this->table,
                $model,
                $id
            ),
            ARRAY_A
        );

        $keyed = [];
        foreach ($rows ?: [] as $row) {
            $keyed[(string) $row['entry_key']] = [
                'id'          => (int) $row['id'],
                'uid'         => (string) $row['uid'],
                'sequence'    => (int) $row['sequence'],
                'fingerprint' => (string) $row['fingerprint'],
            ];
        }

        return $keyed;
    }

    /**
     * findKeysForSubject() for a page of one class's subjects, in one
     * read: subject id => its rows keyed by entry_key. A subject that
     * holds no rows is absent.
     *
     * @param int[] $ids
     * @return array<int, array<string, array{id: int, uid: string, sequence: int, fingerprint: string}>>
     */
    public function findKeysForSubjects(string $model, array $ids): array
    {
        $ids = self::positiveIds($ids);

        if ($model === '' || empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT subject_id, id, entry_key, uid, sequence, fingerprint
                 FROM %i
                 WHERE subject_model = %s
                   AND subject_id IN ({$placeholders})",
                $this->table,
                $model,
                ...$ids
            ),
            ARRAY_A
        );

        $keyed = [];
        foreach ($rows ?: [] as $row) {
            $keyed[(int) $row['subject_id']][(string) $row['entry_key']] = [
                'id'          => (int) $row['id'],
                'uid'         => (string) $row['uid'],
                'sequence'    => (int) $row['sequence'],
                'fingerprint' => (string) $row['fingerprint'],
            ];
        }

        return $keyed;
    }

    /**
     * Highest sequence per uid, across every subject, and across
     * time: the stored rows, or the floor the uid kept when rows of
     * a subject still around were dropped (rememberSequences()),
     * whichever is higher. A reschedule's replacement visit is saved
     * while the original still holds the uid, so the replacement's
     * first row continues the original's sequence instead of
     * starting again at 0; a meeting restored from the trash, or a
     * task given back the due date it lost, continues its own.
     *
     * The floors are a second read, so a site whose floor table is
     * not there yet still answers from its rows.
     *
     * @param string[] $uids
     * @return array<string, int> uid => highest sequence
     */
    public function maxSequencesForUids(array $uids): array
    {
        $uids = array_values(array_unique(array_filter(
            array_map('strval', $uids),
            fn ($uid) => $uid !== ''
        )));

        if (empty($uids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($uids), '%s'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT uid, MAX(sequence) AS max_sequence
                 FROM %i
                 WHERE uid IN ({$placeholders})
                 GROUP BY uid",
                $this->table,
                ...$uids
            ),
            ARRAY_A
        );

        $map = [];
        foreach ($rows ?: [] as $row) {
            $map[(string) $row['uid']] = (int) $row['max_sequence'];
        }

        $floors = $this->db->get_results(
            $this->db->prepare(
                "SELECT uid, sequence
                 FROM %i
                 WHERE uid IN ({$placeholders})",
                CalendarSequenceTable::tableName(),
                ...$uids
            ),
            ARRAY_A
        );

        foreach ($floors ?: [] as $row) {
            $uid       = (string) $row['uid'];
            $map[$uid] = max($map[$uid] ?? -1, (int) $row['sequence']);
        }

        return $map;
    }

    /**
     * Insert or rewrite rows in a single statement, matched on
     * uq_subject_key (subject_model, subject_id, entry_key). Every
     * row must share the same column set. NULL values are written
     * as SQL NULL, as MessageQueueRepository::insertMany() does.
     *
     * A row that already exists has every column rewritten except
     * its identity (id, the subject and entry_key) and created_at.
     * VALUES() rather than a row alias, because MariaDB has no
     * alias form.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function upsertMany(array $rows): bool
    {
        if (empty($rows)) {
            return true;
        }

        $rows    = array_values($rows);
        $columns = array_keys($rows[0]);
        $colList = implode(', ', array_fill(0, count($columns), '%i'));

        $tuples = [];
        $values = [];

        foreach ($rows as $row) {
            $cells = [];
            foreach ($columns as $col) {
                $val = $row[$col] ?? null;
                if ($val === null) {
                    $cells[] = 'NULL';
                } else {
                    $cells[] = '%s';
                    $values[] = $val;
                }
            }
            $tuples[] = '(' . implode(', ', $cells) . ')';
        }

        $updates = [];
        $updateColumns = [];
        foreach ($columns as $col) {
            if (in_array($col, ['id', 'subject_model', 'subject_id', 'entry_key', 'created_at'], true)) {
                continue;
            }
            $updates[] = '%i = VALUES(%i)';
            $updateColumns[] = $col;
            $updateColumns[] = $col;
        }

        $sql = 'INSERT INTO %i (' . $colList . ') VALUES '
             . implode(', ', $tuples)
             . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);

        $result = $this->db->query($this->db->prepare(
            $sql,
            array_merge([$this->table], $columns, $values, $updateColumns)
        ));

        if ($result === false) {
            Log::debug(
                '[CalendarEntryRepository::upsertMany] write failed: '
                . $this->db->last_error
            );
            return false;
        }

        return true;
    }

    /**
     * Delete rows by id. $keepSequences says their subjects live on
     * (a reconcile dropping rows a subject no longer declares), so
     * each uid's highest sequence is kept as its floor first; the
     * orphan sweep, whose subjects are gone, passes false.
     *
     * @param int[] $ids
     * @return int|null Rows deleted, or null when the delete failed
     */
    public function deleteByIds(array $ids, bool $keepSequences = false): ?int
    {
        $ids = self::positiveIds($ids);

        if (empty($ids)) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        if ($keepSequences) {
            $this->rememberSequences("id IN ({$placeholders})", $ids);
        }

        $result = $this->db->query(
            $this->db->prepare(
                "DELETE FROM %i WHERE id IN ({$placeholders})",
                $this->table,
                ...$ids
            )
        );

        return $this->deleted($result);
    }

    /**
     * Every row of the given subjects. $permanent says the subjects
     * are gone for good (a hard delete, a pruned visit), so the
     * floors they own go too; otherwise (the trash) each uid's
     * highest sequence is kept as its floor first, and a restore
     * continues it.
     *
     * @param int[] $subjectIds
     * @return int|null Rows deleted, or null when the delete failed
     */
    public function forgetForSubject(string $model, array $subjectIds, bool $permanent = false): ?int
    {
        $ids = self::positiveIds($subjectIds);

        if ($model === '' || empty($ids)) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        if (!$permanent) {
            $this->rememberSequences("subject_model = %s AND subject_id IN ({$placeholders})", array_merge([$model], $ids));
        }

        $result = $this->db->query(
            $this->db->prepare(
                "DELETE FROM %i
                 WHERE subject_model = %s
                   AND subject_id IN ({$placeholders})",
                $this->table,
                $model,
                ...$ids
            )
        );

        if ($permanent) {
            $this->clearSequencesOf($model, $ids);
        }

        return $this->deleted($result);
    }

    /**
     * Keep, for each uid the rows matching $where carry, the highest
     * sequence among them as the uid's floor, owned by the subject
     * those rows belonged to. An existing floor only ever rises. A
     * failed write is logged and the delete goes ahead: a lost floor
     * costs a calendar app's duplicate, never a missing entry.
     *
     * @param string $where  a condition on the entries table, with placeholders
     * @param array  $params its values
     */
    private function rememberSequences(string $where, array $params): void
    {
        $result = $this->db->query(
            $this->db->prepare(
                "INSERT INTO %i (uid, sequence, subject_model, subject_id)
                 SELECT uid, MAX(sequence), MAX(subject_model), MAX(subject_id)
                 FROM %i
                 WHERE {$where}
                 GROUP BY uid
                 ON DUPLICATE KEY UPDATE
                    subject_model = VALUES(subject_model),
                    subject_id    = VALUES(subject_id),
                    sequence      = GREATEST(sequence, VALUES(sequence))",
                CalendarSequenceTable::tableName(),
                $this->table,
                ...$params
            )
        );

        if ($result === false) {
            Log::debug('[CalendarEntryRepository] sequence floor write failed: ' . $this->db->last_error);
        }
    }

    /**
     * Drop the floors the given subjects own: they are gone for
     * good, so nothing will declare those uids again.
     *
     * @param int[] $subjectIds
     */
    private function clearSequencesOf(string $model, array $subjectIds): void
    {
        $placeholders = implode(', ', array_fill(0, count($subjectIds), '%d'));

        $result = $this->db->query(
            $this->db->prepare(
                "DELETE FROM %i
                 WHERE subject_model = %s
                   AND subject_id IN ({$placeholders})",
                CalendarSequenceTable::tableName(),
                $model,
                ...$subjectIds
            )
        );

        if ($result === false) {
            Log::debug('[CalendarEntryRepository] sequence floor clear failed: ' . $this->db->last_error);
        }
    }

    /**
     * Every row of the given kinds that names $parentId in an entry
     * column, for the children a database cascade removes when the
     * parent is hard-deleted. Only job_id and client_id are parent
     * columns; anything else deletes nothing.
     *
     * @param string[] $kinds
     * @return int|null Rows deleted, or null when the delete failed
     */
    public function forgetForParent(string $column, int $parentId, array $kinds): ?int
    {
        $kinds = self::kinds($kinds);

        if (!in_array($column, self::PARENT_COLUMNS, true) || $parentId <= 0 || empty($kinds)) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($kinds), '%s'));

        // The children went with their parent, so the floors of the
        // uids their rows carry go too. A trashed child holds no rows;
        // the orphan sweep clears its floors (orphanSequenceUids()).
        $cleared = $this->db->query(
            $this->db->prepare(
                "DELETE f FROM %i AS f
                 INNER JOIN %i AS e ON e.uid = f.uid
                 WHERE e.%i = %d
                   AND e.kind IN ({$placeholders})",
                CalendarSequenceTable::tableName(),
                $this->table,
                $column,
                $parentId,
                ...$kinds
            )
        );

        if ($cleared === false) {
            Log::debug('[CalendarEntryRepository] sequence floor clear failed: ' . $this->db->last_error);
        }

        $result = $this->db->query(
            $this->db->prepare(
                "DELETE FROM %i
                 WHERE %i = %d
                   AND kind IN ({$placeholders})",
                $this->table,
                $column,
                $parentId,
                ...$kinds
            )
        );

        return $this->deleted($result);
    }

    /**
     * A DELETE's result as a row count, or null when it failed, so
     * the reconciler can queue the subject for retry rather than
     * leave its stale rows showing as if they were gone.
     */
    private function deleted(int|bool $result): ?int
    {
        if ($result === false) {
            Log::debug('[CalendarEntryRepository] delete failed: ' . $this->db->last_error);
            return null;
        }

        return (int) $result;
    }

    /**
     * Of the given subjects, those holding a row written in the
     * window: a save that reconciled the subject while a cursor page
     * held a copy loaded earlier. Rows are only ever written by the
     * reconciler, with site time, so the window needs no other clock.
     *
     * @param int[] $ids
     * @return int[]
     */
    public function subjectsWrittenBetween(string $model, array $ids, string $from, string $to): array
    {
        $ids = self::positiveIds($ids);

        if ($model === '' || empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        $found = $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT subject_id
                 FROM %i
                 WHERE subject_model = %s
                   AND subject_id IN ({$placeholders})
                   AND updated_at BETWEEN %s AND %s",
                $this->table,
                $model,
                ...array_merge($ids, [$from, $to])
            )
        );

        return array_map('intval', $found ?: []);
    }

    /**
     * Of the given ids on a subject's own table, those whose row was
     * saved in the window (AbstractModel::save(), a trash or a
     * restore, each stamping site time) or no longer exists: a
     * change since a cursor page loaded them that may have left no
     * calendar row behind to show for it (trashed, moved, cancelled,
     * deleted).
     *
     * @param int[] $ids
     * @return int[]
     */
    public function subjectsChangedBetween(string $subjectTable, array $ids, string $from, string $to): array
    {
        $ids = self::positiveIds($ids);

        if ($subjectTable === '' || empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, updated_at FROM %i WHERE id IN ({$placeholders})",
                $subjectTable,
                ...$ids
            ),
            ARRAY_A
        );

        if (!is_array($rows)) {
            return [];
        }

        $changed = array_fill_keys($ids, true);
        foreach ($rows as $row) {
            $at = (string) ($row['updated_at'] ?? '');
            if ($at < $from || $at > $to) {
                unset($changed[(int) $row['id']]);
            }
        }

        return array_keys($changed);
    }

    /**
     * The subjects of the given kinds whose rows name $parentId in
     * an entry column, grouped by model, each with the job id its
     * rows carry: the subjects a parent's hard delete left with
     * their key set to NULL, found by their rows because their own
     * key no longer names the parent.
     *
     * @param string[] $kinds
     * @return array<string, array<int, int>> model => [subject id => job id, 0 for none]
     */
    public function subjectsForParent(string $column, int $parentId, array $kinds): array
    {
        $kinds = self::kinds($kinds);

        if (!in_array($column, self::PARENT_COLUMNS, true) || $parentId <= 0 || empty($kinds)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($kinds), '%s'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT subject_model, subject_id, MAX(job_id) AS job_id
                 FROM %i
                 WHERE %i = %d
                   AND kind IN ({$placeholders})
                 GROUP BY subject_model, subject_id",
                $this->table,
                $column,
                $parentId,
                ...$kinds
            ),
            ARRAY_A
        );

        $grouped = [];
        foreach ($rows ?: [] as $row) {
            $grouped[(string) $row['subject_model']][(int) $row['subject_id']] = (int) $row['job_id'];
        }

        return $grouped;
    }

    // -- ReconcileCalendar sweeps

    /**
     * Rows of a subject class whose subject row is gone, oldest
     * first: what a database cascade or a raw delete left behind.
     *
     * @return int[]
     */
    public function orphanIds(string $model, string $subjectTable, int $limit): array
    {
        $ids = $this->db->get_col(
            $this->db->prepare(
                'SELECT e.id
                 FROM %i AS e
                 LEFT JOIN %i AS s ON s.id = e.subject_id
                 WHERE e.subject_model = %s
                   AND s.id IS NULL
                 ORDER BY e.id
                 LIMIT %d',
                $this->table,
                $subjectTable,
                $model,
                $limit
            )
        );

        return array_map('intval', $ids ?: []);
    }

    /**
     * Uids whose floor is owned by a subject of the class whose row
     * is gone: what a cascade or a raw delete left behind, or a
     * failed clear. The orphan sweep deletes them
     * (clearSequenceUids()).
     *
     * @return string[]
     */
    public function orphanSequenceUids(string $model, string $subjectTable, int $limit): array
    {
        $uids = $this->db->get_col(
            $this->db->prepare(
                'SELECT f.uid
                 FROM %i AS f
                 LEFT JOIN %i AS s ON s.id = f.subject_id
                 WHERE f.subject_model = %s
                   AND s.id IS NULL
                 ORDER BY f.uid
                 LIMIT %d',
                CalendarSequenceTable::tableName(),
                $subjectTable,
                $model,
                $limit
            )
        );

        return array_map('strval', $uids ?: []);
    }

    /**
     * @param string[] $uids
     * @return int|null Floors deleted, or null when the delete failed
     */
    public function clearSequenceUids(array $uids): ?int
    {
        $uids = array_values(array_filter(array_map('strval', $uids), static fn (string $uid): bool => $uid !== ''));

        if ($uids === []) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($uids), '%s'));

        $result = $this->db->query(
            $this->db->prepare(
                "DELETE FROM %i WHERE uid IN ({$placeholders})",
                CalendarSequenceTable::tableName(),
                ...$uids
            )
        );

        return $this->deleted($result);
    }

    /**
     * One keyset page of subject ids, ascending, after $afterId.
     * $type narrows a shared (STI) table to one model; $column and
     * $parentId narrow it to one parent's children.
     *
     * @return int[]
     */
    public function subjectIdsAfter(
        string $subjectTable,
        int $afterId,
        int $limit,
        string $type = '',
        string $column = '',
        int $parentId = 0
    ): array {
        $where  = ['id > %d'];
        $params = [$subjectTable, $afterId];

        if ($type !== '') {
            $where[]  = 'type = %s';
            $params[] = $type;
        }

        if ($column !== '') {
            $where[]  = '%i = %d';
            $params[] = $column;
            $params[] = $parentId;
        }

        $params[] = $limit;

        $ids = $this->db->get_col(
            $this->db->prepare(
                'SELECT id FROM %i WHERE ' . implode(' AND ', $where) . ' ORDER BY id LIMIT %d',
                $params
            )
        );

        return array_map('intval', $ids ?: []);
    }

    /**
     * Point the stored rows of a job's visits or tasks at the job's
     * current lead, for the while a fan-out waits on the rebuild
     * cursor: lists, feeds and conflict labels scope on the stored
     * user_id and lead_user_id, and would otherwise follow the old
     * lead until the cursor got there. Writes what the declaration
     * would (a visit's lead, and its person when it has no assignee
     * of its own and was not left unassigned, whose person stays
     * nobody; a task's person and lead are both the job's lead),
     * keeps updated_at, and leaves fingerprint and sequence alone, so
     * the cursor still re-declares each row and bumps its SEQUENCE.
     * Only the visit and task kinds; a meeting's host is its own.
     *
     * @return int Rows changed
     */
    public function readdressToJobLead(string $kind, string $subjectModel, int $jobId): int
    {
        if ($jobId <= 0) {
            return 0;
        }

        if ($kind === CalendarEntry::KIND_VISIT) {
            $sql = 'UPDATE %i AS e
                    JOIN %i AS j ON j.id = e.job_id
                    JOIN %i AS v ON v.id = e.subject_id
                    SET e.lead_user_id = NULLIF(j.assigned_to, 0),
                        e.user_id = CASE WHEN COALESCE(v.assigned_user_id, 0) = 0 AND v.unassigned = 0
                            THEN NULLIF(j.assigned_to, 0) ELSE e.user_id END,
                        e.updated_at = e.updated_at
                    WHERE e.job_id = %d AND e.kind = %s AND e.subject_model = %s';
            $params = [$this->table, JobTable::tableName(), ServiceVisitTable::tableName(), $jobId, $kind, $subjectModel];
        } elseif ($kind === CalendarEntry::KIND_TASK) {
            $sql = 'UPDATE %i AS e
                    JOIN %i AS j ON j.id = e.job_id
                    SET e.user_id = NULLIF(j.assigned_to, 0),
                        e.lead_user_id = NULLIF(j.assigned_to, 0),
                        e.updated_at = e.updated_at
                    WHERE e.job_id = %d AND e.kind = %s AND e.subject_model = %s';
            $params = [$this->table, JobTable::tableName(), $jobId, $kind, $subjectModel];
        } else {
            return 0;
        }

        $result = $this->db->query($this->db->prepare($sql, $params));

        return $result === false ? 0 : (int) $result;
    }

    /**
     * How many subject rows name $parentId in $column, so a parent
     * change can tell a small fan-out it runs inline from one it
     * hands to the rebuild cursor.
     */
    public function countSubjectRows(
        string $subjectTable,
        string $column,
        int $parentId,
        string $type = ''
    ): int {
        $where  = ['%i = %d'];
        $params = [$subjectTable, $column, $parentId];

        if ($type !== '') {
            $where[]  = 'type = %s';
            $params[] = $type;
        }

        return (int) $this->db->get_var(
            $this->db->prepare(
                'SELECT COUNT(*) FROM %i WHERE ' . implode(' AND ', $where),
                $params
            )
        );
    }

    /**
     * One keyset page of subject ids, ascending, after $afterId,
     * for the daily re-declare: subjects with any of $dateColumns
     * between $from and $to (inclusive dates), and subjects that
     * hold a row starting in that range, so a subject whose dates
     * moved out of the range while its rows stayed in it is still
     * checked.
     *
     * $span names a subject's first and last day columns when its
     * one row covers the days between (a project). It also takes a
     * subject whose span overlaps the range, and one holding a row
     * that does, since a span can cover the range with neither date
     * nor the row's start inside it.
     *
     * @param string[] $dateColumns
     * @param string[] $span Empty, or the first and last day columns
     * @return int[]
     */
    public function subjectIdsDatedBetween(
        string $model,
        string $subjectTable,
        array $dateColumns,
        string $from,
        string $to,
        int $afterId,
        int $limit,
        string $type = '',
        array $span = []
    ): array {
        $where  = ['id > %d'];
        $params = [$subjectTable, $afterId];

        if ($type !== '') {
            $where[]  = 'type = %s';
            $params[] = $type;
        }

        $dated = [];
        foreach ($dateColumns as $column) {
            $dated[]  = '%i BETWEEN %s AND %s';
            $params[] = (string) $column;
            $params[] = $from;
            $params[] = $to;
        }

        $rangeStart = $from . ' 00:00:00';
        $rangeEnd   = gmdate('Y-m-d', strtotime($to . ' 00:00:00 UTC +1 day')) . ' 00:00:00';

        if (count($span) === 2) {
            [$first, $last] = array_map('strval', array_values($span));

            $dated[] = '(COALESCE(%i, %i) <= %s AND COALESCE(%i, %i) >= %s)';
            array_push($params, $first, $last, $to, $last, $first, $from);

            $dated[] = 'id IN (SELECT subject_id FROM %i
                               WHERE subject_model = %s
                                 AND starts_at < %s
                                 AND ends_at > %s)';
            array_push($params, $this->table, $model, $rangeEnd, $rangeStart);
        } else {
            $dated[] = 'id IN (SELECT subject_id FROM %i
                               WHERE subject_model = %s
                                 AND starts_at >= %s
                                 AND starts_at < %s)';
            array_push($params, $this->table, $model, $rangeStart, $rangeEnd);
        }

        $where[]  = '(' . implode(' OR ', $dated) . ')';
        $params[] = $limit;

        $ids = $this->db->get_col(
            $this->db->prepare(
                'SELECT id FROM %i WHERE ' . implode(' AND ', $where) . ' ORDER BY id LIMIT %d',
                $params
            )
        );

        return array_map('intval', $ids ?: []);
    }

    // -- Read side (Part 10)

    /**
     * The rows of a window, in order of start, at most $limit. A
     * scope's branches (and a project branch) come back as one
     * UNION ALL, each branch capped on its own index before the
     * outer cap. The branches never overlap; the id check below is
     * a backstop.
     *
     * $scope is 'all', 'mine', 'lead', 'own', 'unassigned' or
     * 'user' ('mine', 'lead', 'own' and 'user' read $userId), and
     * $from and $to are site-local 'Y-m-d H:i:s' bounds, [from, to).
     * An unknown scope or no kinds asks nothing.
     *
     * $latestFirst turns the order round, so the cap keeps the rows
     * nearest $to and drops the earliest. $timedFirst reads the timed
     * rows ahead of the all-day ones (all_day, then start), so on a
     * day past its cap the untimed rows, which all start at midnight,
     * are what the cap drops rather than the timed schedule (Part 7);
     * it is for one day's read, whose callers partition the rows
     * themselves.
     *
     * @param string[] $kinds
     * @return CalendarEntry[]
     */
    public function window(
        string $scope,
        int $userId,
        array $kinds,
        string $from,
        string $to,
        int $limit,
        bool $includeInactive = true,
        bool $spansOnly = false,
        bool $latestFirst = false,
        bool $timedFirst = false
    ): array {
        $statement = $this->statement(
            $latestFirst ? self::SHAPE_LATEST : self::SHAPE_ROWS,
            $scope, $userId, $kinds, $from, $to, $includeInactive, $spansOnly, max(1, $limit), 0, $timedFirst
        );

        if ($statement === null) {
            return [];
        }

        $rows = $this->db->get_results($this->db->prepare($statement[0], $statement[1]), ARRAY_A);

        $entries = [];
        foreach ($rows ?: [] as $row) {
            $id = (int) $row['id'];
            if (!isset($entries[$id])) {
                $entries[$id] = $this->hydrateRow($row);
            }
        }

        return array_values($entries);
    }

    /**
     * How many rows window() would return with no cap, for the
     * "+N more" line once a window is truncated.
     *
     * @param string[] $kinds
     */
    public function countWindow(
        string $scope,
        int $userId,
        array $kinds,
        string $from,
        string $to,
        bool $includeInactive = true,
        bool $spansOnly = false
    ): int {
        $statement = $this->statement(
            self::SHAPE_COUNT, $scope, $userId, $kinds, $from, $to, $includeInactive, $spansOnly
        );

        if ($statement === null) {
            return 0;
        }

        return (int) $this->db->get_var($this->db->prepare($statement[0], $statement[1]));
    }

    /**
     * Rows per day across a range, for the week strip and the month
     * grid. Projects are left out: their one row spans days, and
     * the grids draw them as bars.
     *
     * @param string[] $kinds
     * @return array<string, int> Y-m-d => rows, in date order
     */
    public function dayCounts(
        string $scope,
        int $userId,
        array $kinds,
        string $from,
        string $to,
        bool $includeInactive = true
    ): array {
        return $this->dayCountsSplit($scope, $userId, $kinds, $from, $to, $includeInactive)['all'];
    }

    /**
     * dayCounts() and, from the same read, the rows per day that are
     * not a day of a multi-day visit. The month grid draws those
     * spans as bars, so its dots count the single-day rows only
     * while its "N items" keeps them all.
     *
     * @param string[] $kinds
     * @return array{all: array<string, int>, single: array<string, int>} Y-m-d keyed, in date order
     */
    public function dayCountsSplit(
        string $scope,
        int $userId,
        array $kinds,
        string $from,
        string $to,
        bool $includeInactive = true
    ): array {
        $statement = $this->statement(
            self::SHAPE_DAYS, $scope, $userId, $kinds, $from, $to, $includeInactive
        );

        if ($statement === null) {
            return ['all' => [], 'single' => []];
        }

        $rows = $this->db->get_results($this->db->prepare($statement[0], $statement[1]), ARRAY_A);

        $all    = [];
        $single = [];
        foreach ($rows ?: [] as $row) {
            $all[(string) $row['d']]    = (int) $row['n'];
            $single[(string) $row['d']] = (int) $row['s'];
        }

        ksort($all);
        ksort($single);

        return ['all' => $all, 'single' => $single];
    }

    /**
     * Scheduled visits whose last day falls in [from, to): those
     * still waiting for a completed log. Only a span's last row
     * counts (span_day = span_days), so a ten-day visit is one.
     *
     * @return array{count: int, earliest: string} earliest is the
     *         first such last day, Y-m-d, or '' when there is none
     */
    public function needsLog(string $scope, int $userId, string $from, string $to): array
    {
        $statement = $this->statement(
            self::SHAPE_NEEDS, $scope, $userId, [CalendarEntry::KIND_VISIT], $from, $to
        );

        if ($statement === null) {
            return ['count' => 0, 'earliest' => ''];
        }

        $row = $this->db->get_row($this->db->prepare($statement[0], $statement[1]), ARRAY_A);

        return [
            'count'    => (int) ($row['n'] ?? 0),
            'earliest' => (string) ($row['earliest'] ?? ''),
        ];
    }

    /**
     * Scheduled and completed visit rows starting in [from, to),
     * counted in the database: the team line's visit count once its
     * day read is past the cap.
     */
    public function countLiveVisits(string $scope, int $userId, string $from, string $to): int
    {
        $statement = $this->statement(
            self::SHAPE_VISITS, $scope, $userId, [CalendarEntry::KIND_VISIT], $from, $to
        );

        if ($statement === null) {
            return 0;
        }

        return (int) $this->db->get_var($this->db->prepare($statement[0], $statement[1]));
    }

    /**
     * One row by id, unless the parent guard hides it. No scope:
     * the caller checks the viewer against the subject.
     */
    public function findVisible(int $id): ?CalendarEntry
    {
        $statement = $this->statement(self::SHAPE_ONE, 'all', 0, [], '', '', true, false, 1, $id);

        if ($statement === null) {
            return null;
        }

        $row = $this->db->get_row($this->db->prepare($statement[0], $statement[1]), ARRAY_A);
        $entry = $row ? $this->hydrateRow($row) : null;

        return $entry instanceof CalendarEntry ? $entry : null;
    }

    /**
     * A subject's first (or only) row, read on uq_subject_key, for
     * the per-record .ics links to take its uid and sequence from.
     * No parent guard: those links serve the record their URL names,
     * and the controller has already decided it may be published.
     */
    public function findMain(string $model, int $id): ?CalendarEntry
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->db->get_row(
            $this->db->prepare(
                'SELECT * FROM %i WHERE subject_model = %s AND subject_id = %d AND entry_key = %s LIMIT 1',
                $this->table,
                $model,
                $id,
                CalendarEntry::ENTRY_MAIN
            ),
            ARRAY_A
        );

        $entry = $row ? $this->hydrateRow($row) : null;

        return $entry instanceof CalendarEntry ? $entry : null;
    }

    /**
     * The rows that can collide with a booking for one person
     * (Part 9): their visits that are scheduled or completed and
     * their accepted meetings starting in [from, to), read on
     * idx_user_start behind the parent guard, in order of start.
     *
     * $slot is the candidate's [start, end) in minutes of the day.
     * Only rows that can meet it are read: all-day rows, and rows
     * that block time and whose own minutes overlap it, a row that
     * runs past its day ending at midnight as CalendarService::slot()
     * reads it. With no slot (an untimed candidate) only the all-day
     * rows are. So the read holds what conflicts, not everything the
     * person has on those days, and CalendarService::conflicts()
     * still makes the final call on each row. $limit is the caller's
     * cap plus one, so it can tell a full read from a cut one.
     *
     * $excludeVisitIds are the visits being changed: their own rows
     * never conflict with themselves, so a multi-day visit moved by
     * a few days does not collide with its old days.
     *
     * @param int[]                      $excludeVisitIds
     * @param array{0: int, 1: int}|null $slot
     * @return CalendarEntry[]
     */
    public function overlapping(
        int $userId,
        string $from,
        string $to,
        array $excludeVisitIds = [],
        ?array $slot = null,
        int $limit = 201
    ): array {
        if ($userId <= 0) {
            return [];
        }

        $where = [
            'e.user_id = %d',
            'e.starts_at >= %s AND e.starts_at < %s',
            '((e.kind = %s AND e.status IN (%s, %s)) OR (e.kind = %s AND e.status = %s))',
        ];

        $params = [
            $userId,
            $from,
            $to,
            CalendarEntry::KIND_VISIT,
            ServiceVisit::STATUS_SCHEDULED,
            ServiceVisit::STATUS_COMPLETED,
            CalendarEntry::KIND_MEETING,
            'accepted',
        ];

        if ($slot === null) {
            $where[] = 'e.all_day = 1';
        } else {
            $where[] = '(e.all_day = 1 OR (e.blocks_time = 1'
                . ' AND HOUR(e.starts_at) * 60 + MINUTE(e.starts_at) < %d'
                . ' AND (DATE(e.ends_at) > DATE(e.starts_at)'
                . ' OR HOUR(e.ends_at) * 60 + MINUTE(e.ends_at) > %d)))';
            array_push($params, (int) $slot[1], (int) $slot[0]);
        }

        $exclude = self::positiveIds($excludeVisitIds);

        if (!empty($exclude)) {
            $where[] = 'NOT (e.subject_model = %s AND e.subject_id IN ('
                . implode(', ', array_fill(0, count($exclude), '%d')) . '))';
            array_push($params, ServiceVisit::class, ...$exclude);
        }

        [$sql, $params] = $this->branch(self::SHAPE_ROWS, $where, $params, $limit, 'idx_user_start');

        $rows = $this->db->get_results($this->db->prepare($sql, $params), ARRAY_A);

        $entries = [];
        foreach ($rows ?: [] as $row) {
            $id = (int) $row['id'];
            if (!isset($entries[$id])) {
                $entries[$id] = $this->hydrateRow($row);
            }
        }

        return array_values($entries);
    }

    /**
     * The one statement builder behind window(), countWindow(),
     * dayCounts(), needsLog() and findVisible(), returned as
     * [sql, params] for $wpdb->prepare(), or null when there is
     * nothing to ask (an unknown scope, no kinds, no id). Private;
     * a check reaches it through ReflectionMethod, e.g.
     *
     *   statement('rows', 'mine', 7, ['visit', 'meeting', 'task', 'project'],
     *             '2026-10-12 00:00:00', '2026-10-19 00:00:00', true, false, 501)
     *
     * $shape is 'rows', 'latest' (rows in reverse order), 'count',
     * 'days', 'needs' or 'one'; 'one' reads only $entryId.
     *
     * Hand-written rather than QueryBuilder, which emits unqualified
     * column names once a join is added. Each branch is a bounded
     * range on one index:
     *
     *   day kinds  e.kind IN (..) AND e.starts_at >= from AND < to
     *   projects   e.kind = 'project' AND e.ends_at > from AND
     *              e.starts_at < to (idx_kind_end; one row covers
     *              its span, so it is caught by its end)
     *
     * and a scope predicate picks the day branch's index: mine and
     * user on user_id (idx_user_start), lead on lead_user_id
     * (idx_lead_start), unassigned on user_id IS NULL
     * (idx_user_start), all on idx_start. own is two branches per
     * group, the rows the user holds and the rows they lead that
     * someone else (or nobody) holds, which never meet, so no
     * DISTINCT is needed. Each branch names its index (FORCE
     * INDEX), so the plan never turns on a small table's statistics.
     *
     * Every branch binds the entries table as %i and ends with the
     * parent guard, whose two tables follow as %i, so the params
     * run in the order their placeholders appear.
     *
     * @param string[] $kinds
     * @return array{0: string, 1: array<int, mixed>}|null
     */
    private function statement(
        string $shape,
        string $scope,
        int $userId,
        array $kinds,
        string $from,
        string $to,
        bool $includeInactive = true,
        bool $spansOnly = false,
        int $limit = 0,
        int $entryId = 0,
        bool $timedFirst = false
    ): ?array {
        if ($shape === self::SHAPE_ONE) {
            if ($entryId <= 0) {
                return null;
            }

            [$sql, $params] = $this->branch($shape, ['e.id = %d'], [$entryId]);

            return [$sql . ' LIMIT 1', $params];
        }

        $kinds = self::kinds($kinds);

        if (!in_array($scope, self::READ_SCOPES, true) || empty($kinds)) {
            return null;
        }

        $branches = [];

        foreach ($this->rangeGroups($shape, $kinds, $from, $to, $spansOnly) as [$range, $rangeParams, $rangeIndex]) {
            foreach (self::scopePredicates($scope, $userId) as [$owner, $ownerParams, $ownerIndex]) {
                $where  = $owner !== '' ? [$owner, $range] : [$range];
                $params = array_merge($ownerParams, $rangeParams);

                if ($shape === self::SHAPE_NEEDS) {
                    $where[]  = 'e.status = %s AND e.span_day = e.span_days';
                    $params[] = 'scheduled';
                } elseif ($shape === self::SHAPE_VISITS) {
                    $where[] = 'e.status IN ('
                        . implode(', ', array_fill(0, count(self::LIVE_VISIT_STATUSES), '%s'))
                        . ')';
                    array_push($params, ...self::LIVE_VISIT_STATUSES);
                } elseif (!$includeInactive) {
                    $where[] = '(e.status IS NULL OR e.status NOT IN ('
                        . implode(', ', array_fill(0, count(CalendarEntry::INACTIVE_STATUSES), '%s'))
                        . '))';
                    array_push($params, ...CalendarEntry::INACTIVE_STATUSES);
                }

                $branches[] = $this->branch($shape, $where, $params, $limit, $rangeIndex ?? $ownerIndex, $timedFirst);
            }
        }

        if (empty($branches)) {
            return null;
        }

        $sql    = array_column($branches, 0);
        $params = array_merge(...array_column($branches, 1));

        // The derived tables below join plain SELECTs: a branch
        // there needs no ORDER BY or LIMIT of its own, and older
        // MySQL refuses a parenthesised SELECT as the first member
        // of a derived table's union.
        return match ($shape) {
            self::SHAPE_ROWS, self::SHAPE_LATEST => count($sql) === 1
                ? [$sql[0], $params]
                : [
                    '(' . implode(') UNION ALL (', $sql) . ') ORDER BY '
                        . self::rowOrder($shape, '', $timedFirst) . ' LIMIT %d',
                    array_merge($params, [max(1, $limit)]),
                ],
            self::SHAPE_COUNT => [
                'SELECT COUNT(*) FROM (' . implode(' UNION ALL ', $sql) . ') AS t',
                $params,
            ],
            self::SHAPE_DAYS => [
                'SELECT d, SUM(n) AS n, SUM(s) AS s FROM (' . implode(' UNION ALL ', $sql) . ') AS t GROUP BY d',
                $params,
            ],
            self::SHAPE_NEEDS => [
                'SELECT SUM(n) AS n, MIN(earliest) AS earliest FROM ('
                    . implode(' UNION ALL ', $sql) . ') AS t',
                $params,
            ],
            self::SHAPE_VISITS => [
                'SELECT SUM(n) AS n FROM (' . implode(' UNION ALL ', $sql) . ') AS t',
                $params,
            ],
            default => null,
        };
    }

    /**
     * The range predicate of each kind group a shape reads, with
     * its params and, for projects, the index it reads: the day
     * kinds on starts_at (the scope picks their index), and
     * projects, when asked for and only where a shape lists rows,
     * on ends_at through idx_kind_end.
     *
     * $spansOnly keeps the day kinds to multi-day rows, and of those
     * only the ones a month's bar starts on: a span's first day, and
     * any of its days that opens a week, counted in sevens from
     * $from; and today's, which a bar of a span running today opens
     * (CalendarMonth::openingId()). A visit across the whole
     * six-week grid is then seven rows rather than forty-two, so
     * long visits do not crowd later ones out of the cap.
     *
     * @param string[] $kinds
     * @return array<int, array{0: string, 1: array<int, mixed>, 2: ?string}>
     */
    private function rangeGroups(string $shape, array $kinds, string $from, string $to, bool $spansOnly): array
    {
        $groups   = [];
        $dayKinds = array_values(array_diff($kinds, [CalendarEntry::KIND_PROJECT]));

        if (!empty($dayKinds)) {
            $sql    = 'e.kind IN (' . implode(', ', array_fill(0, count($dayKinds), '%s')) . ')'
                    . ' AND e.starts_at >= %s AND e.starts_at < %s';
            $params = array_merge($dayKinds, [$from, $to]);

            if ($spansOnly) {
                $today    = current_time('Y-m-d');
                $tomorrow = gmdate('Y-m-d', strtotime($today . ' +1 day'));

                $sql .= ' AND e.span_days > 1 AND (e.span_day = 1 OR MOD(DATEDIFF(e.starts_at, %s), 7) = 0'
                      . ' OR (e.starts_at >= %s AND e.starts_at < %s))';
                array_push($params, $from, $today . ' 00:00:00', $tomorrow . ' 00:00:00');
            }

            $groups[] = [$sql, $params, null];
        }

        $listsRows = in_array($shape, [self::SHAPE_ROWS, self::SHAPE_LATEST, self::SHAPE_COUNT], true);

        if ($listsRows && in_array(CalendarEntry::KIND_PROJECT, $kinds, true)) {
            $groups[] = [
                'e.kind = %s AND e.ends_at > %s AND e.starts_at < %s',
                [CalendarEntry::KIND_PROJECT, $from, $to],
                'idx_kind_end',
            ];
        }

        return $groups;
    }

    /**
     * Who a scope reads, as one or two alternative predicates (own
     * is two), each with its params and the index a day branch
     * reads it through. 'all' is one empty predicate on idx_start.
     *
     * @return array<int, array{0: string, 1: array<int, mixed>, 2: string}>
     */
    private static function scopePredicates(string $scope, int $userId): array
    {
        return match ($scope) {
            'mine', 'user' => [['e.user_id = %d', [$userId], 'idx_user_start']],
            'lead'         => [['e.lead_user_id = %d', [$userId], 'idx_lead_start']],
            'unassigned'   => [['e.user_id IS NULL', [], 'idx_user_start']],
            'own'          => [
                ['e.user_id = %d', [$userId], 'idx_user_start'],
                [
                    'e.lead_user_id = %d AND (e.user_id IS NULL OR e.user_id <> %d)',
                    [$userId, $userId],
                    'idx_lead_start',
                ],
            ],
            default        => [['', [], 'idx_start']],
        };
    }

    /**
     * One SELECT over the entries table for $shape, read through
     * $index when one is named, its WHERE the given predicates and
     * then the parent guard.
     *
     * @param string[] $where
     * @param array<int, mixed> $params
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function branch(
        string $shape,
        array $where,
        array $params,
        int $limit = 0,
        ?string $index = null,
        bool $timedFirst = false
    ): array {
        [$guard, $guardParams] = self::parentGuard('e');

        $select = match ($shape) {
            self::SHAPE_COUNT => 'SELECT e.id',
            self::SHAPE_DAYS  => 'SELECT DATE(e.starts_at) AS d, COUNT(*) AS n,'
                . ' SUM(CASE WHEN e.span_days > 1 THEN 0 ELSE 1 END) AS s',
            self::SHAPE_NEEDS => 'SELECT COUNT(*) AS n, MIN(DATE(e.starts_at)) AS earliest',
            self::SHAPE_VISITS => 'SELECT COUNT(*) AS n',
            default           => 'SELECT e.*',
        };

        $sql = $select . ' FROM %i AS e'
             . ($index !== null ? ' FORCE INDEX (%i)' : '')
             . ' WHERE ' . implode(' AND ', $where) . ' AND ' . $guard;

        $params = array_merge(
            [$this->table],
            $index !== null ? [$index] : [],
            $params,
            $guardParams
        );

        if ($shape === self::SHAPE_DAYS) {
            $sql .= ' GROUP BY d';
        } elseif ($shape === self::SHAPE_ROWS || $shape === self::SHAPE_LATEST) {
            $sql     .= ' ORDER BY ' . self::rowOrder($shape, 'e.', $timedFirst) . ' LIMIT %d';
            $params[] = max(1, $limit);
        }

        return [$sql, $params];
    }

    /**
     * A row shape's ORDER BY: by start, then id, latest first for
     * SHAPE_LATEST; timed rows ahead of all-day ones first when
     * $timedFirst. Each branch's own LIMIT and the outer UNION's
     * take the same order, so a capped branch never drops a timed
     * row the outer order would have kept.
     */
    private static function rowOrder(string $shape, string $prefix, bool $timedFirst = false): string
    {
        $direction = $shape === self::SHAPE_LATEST ? ' DESC' : '';

        return ($timedFirst ? $prefix . 'all_day, ' : '')
            . $prefix . 'starts_at' . $direction . ', ' . $prefix . 'id' . $direction;
    }

    // -- Parent guard (Part 1)

    /**
     * The entries whose job and client are live, as a predicate on
     * $alias and its params in textual order: each subquery binds
     * its table as %i.
     *
     * A visit or task whose service or job is trashed or a draft
     * keeps its row, so every read that shows entries applies this.
     * A row is dropped only when its job exists and is trashed or a
     * draft, or its client exists and is trashed, never when the
     * parent is gone: fk_job_client and fk_meeting_job are SET NULL,
     * so a job outlives its client and a meeting its job, and a NULL
     * id matches no parent row. A draft client is only a client with
     * no email or phone yet; a service linked to one is live and its
     * visits stay on the calendar.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function parentGuard(string $alias): array
    {
        $a = $alias === '' ? '' : $alias . '.';

        return [
            '(NOT EXISTS (SELECT 1 FROM %i AS guard_j WHERE guard_j.id = ' . $a . 'job_id'
                . ' AND (guard_j.deleted_at IS NOT NULL OR guard_j.draft = 1))'
                . ' AND NOT EXISTS (SELECT 1 FROM %i AS guard_c WHERE guard_c.id = ' . $a . 'client_id'
                . ' AND guard_c.deleted_at IS NOT NULL))',
            [JobTable::tableName(), ClientTable::tableName()],
        ];
    }

    // -- View-mode scope

    /**
     * The entries table has no deleted_at or draft columns, and
     * nothing lists it through the paginator, so there is nothing
     * to scope.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    /**
     * @param array<int, mixed> $kinds
     * @return string[]
     */
    private static function kinds(array $kinds): array
    {
        return array_values(array_unique(array_filter(
            array_map('strval', $kinds),
            fn ($kind) => $kind !== ''
        )));
    }

    /**
     * @param array<int, mixed> $ids
     * @return int[]
     */
    private static function positiveIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn ($id) => $id > 0
        )));
    }
}
