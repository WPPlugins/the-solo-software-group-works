<?php
// src/Service/CalendarReconciler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Repository\CalendarEntryRepository;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;

/**
 * Converges the calendar table to match what a subject declares.
 * Reads calendarEntries() from the subject, reads the rows it holds
 * now, then:
 *
 *   - deletes rows whose entry_key is no longer declared
 *   - writes declared rows that are new or whose fingerprint moved
 *
 * and leaves every other row alone, so updated_at and sequence move
 * only when the event did. Nothing else in the codebase inserts,
 * updates or deletes a calendar row.
 *
 * Fired from:
 *   1. AbstractModel::save() after any subject save where the
 *      calendar fingerprint changed, and restore(). The generator
 *      holds its new visits' reconciles back
 *      (AbstractModel::holdingReconciles()) and writes their rows
 *      in pages once its lock is released (reconcileNew()).
 *   2. Parent saves that change what children inherit (a service's
 *      time, a job's lead): redeclareChildren(), inline up to
 *      FANOUT_LIMIT rows, else through the rebuild cursor.
 *   3. ReconcileCalendar: the retry list, the rebuild cursor and the
 *      daily orphan sweep, re-declare and drift count.
 *
 * Raw deletes that bypass the model call forget() (a pruned visit)
 * or forgetChildren() (a hard-deleted parent whose children go by
 * database cascade); redeclareSurvivors() re-declares the subjects
 * such a delete leaves behind with their key set to NULL.
 *
 * Sequence: a row that keeps its uid counts on from its own
 * sequence. Any other written row continues the highest sequence
 * stored for its uid under any subject, or starts at 0 for a uid
 * never seen. A reschedule saves the replacement visit while the
 * original's row still holds the uid, so the uid's SEQUENCE keeps
 * rising and a subscribed calendar moves the event instead of
 * duplicating it. A removed row is simply gone: a feed deletes an
 * event by leaving it out, so there are no tombstones.
 *
 * Retry and rebuild state lives in two options, each changed only
 * under RETRY_LOCK, and no reconcile runs while the lock is held, so
 * nothing nests it. Concurrent reconciles of one subject converge on
 * uq_subject_key: the write is an upsert.
 */
final class CalendarReconciler
{
    /** Children a parent save re-declares inline; past this, the cursor. */
    public const FANOUT_LIMIT = 50;

    /** Subject rows per rebuild-cursor page. */
    public const PAGE_SIZE = 200;

    /**
     * array<"{class}#{id}", string>: subjects whose reconcile threw,
     * each with the stamp of its latest queueing.
     */
    public const RETRY_OPTION = 'tssg_works_calendar_retry';

    /** Held for every read-modify-write of the retry and rebuild options. */
    public const RETRY_LOCK = 'tssg_works_calendar_retry';

    /** List of cursor jobs: phase, model, column, parent, after, gen. */
    public const REBUILD_OPTION = 'tssg_works_calendar_rebuild';

    /** day, running, count, at: the daily pass and its last drift count. */
    public const DRIFT_OPTION = 'tssg_works_calendar_drift';

    private const LOCK_TTL  = 10;
    private const LOCK_WAIT = 5;

    /** Past this many keys the retry list becomes one full rebuild. */
    private const RETRY_CAP = 500;

    private const PHASES       = ['seed', 'rebuild', 'orphans', 'verify', 'drift'];
    private const DAILY_PHASES = ['orphans', 'verify', 'drift'];

    /** The daily re-declare covers today-7 to today+30. */
    private const VERIFY_DAYS_BEFORE = 7;
    private const VERIFY_DAYS_AFTER  = 30;

    // -- Kinds

    /**
     * Every class that declares entries, with the date columns the
     * daily re-declare reads: class => columns, from the kinds each
     * app declares (CalendarEntry::kinds()). Presence-tolerant like
     * Tasks::TASKS: every lookup checks class_exists() first.
     *
     * @return array<class-string, list<string>>
     */
    public static function subjects(): array
    {
        return self::maps()['subjects'];
    }

    /**
     * What the engine reads per class and per entry column, derived
     * once from CalendarEntry::kinds():
     *
     *   subjects    class => the date columns the daily re-declare
     *               reads
     *   spans       class => first and last date column, for a
     *               subject whose two dates are a span rather than
     *               alternatives and that declares one row across it:
     *               the daily re-declare also takes one whose span
     *               covers the whole range, though neither date falls
     *               inside it (a multi-day visit needs no entry, since
     *               it keeps a row per day)
     *   jobColumns  class => the column on its own table that holds
     *               the job id its rows carry, so a job's worth of
     *               survivors can go on the rebuild cursor; a survivor
     *               of any other class goes on the retry list
     *   leadKinds   class => kind, for the subjects with a job column,
     *               whose stored rows a lead change re-addresses ahead
     *               of the cursor (readdressToJobLead())
     *   cascades    entry column => the kinds whose subject row goes
     *               with the parent in a database cascade PHP never
     *               sees (the CRM's visits, tasks and projects from
     *               the job, its meetings from the client)
     *   setNull     entry column => the kinds whose subject outlives
     *               the parent's hard delete with its key set to NULL
     *
     * @return array<string, array>
     */
    private static function maps(): array
    {
        static $maps = null;

        if ($maps !== null) {
            return $maps;
        }

        $maps = [
            'subjects'   => [],
            'spans'      => [],
            'jobColumns' => [],
            'leadKinds'  => [],
            'cascades'   => [],
            'setNull'    => [],
        ];

        foreach (CalendarEntry::kinds() as $kind => $row) {
            $class = $row['subject'];

            $maps['subjects'][$class] = $row['dates'];

            if ($row['span']) {
                $maps['spans'][$class] = $row['dates'];
            }

            if ($row['jobColumn'] !== '') {
                $maps['jobColumns'][$class] = $row['jobColumn'];
                $maps['leadKinds'][$class]  = $kind;
            }

            foreach ($row['parentCascade'] as $column) {
                $maps['cascades'][$column][] = $kind;
            }

            foreach ($row['parentSetNull'] as $column) {
                $maps['setNull'][$column][] = $kind;
            }
        }

        return $maps;
    }

    // -- Reconcile

    /**
     * Bring one subject's rows in line with its declaration.
     *
     * $isNew says the subject was inserted in this request
     * (AbstractModel::save() knows): it holds no rows yet, and a uid
     * built from its own id (ownsUid()) has no history, so neither
     * is read back. A uid it inherits, a replacement visit's chain
     * root, still continues that chain's sequence. An id reused
     * after a delete could find rows left behind; the upsert takes
     * them over, and the daily re-declare covers the rest.
     *
     * @return int Rows written plus rows deleted; 0 means nothing changed
     * @throws \RuntimeException When the write or the stale delete fails
     */
    public static function reconcile(HasCalendarEntries $subject, bool $isNew = false): int
    {
        $model = get_class($subject);
        $id    = (int) ($subject->id ?? 0);

        if ($id <= 0) {
            return 0;
        }

        $desired = self::declared($subject);

        $repo   = new CalendarEntryRepository();
        $stored = $isNew ? [] : $repo->findKeysForSubject($model, $id);

        // New rows, and rows whose declaration moved.
        $changed      = [];
        $fingerprints = [];
        foreach ($desired as $key => $row) {
            $fingerprint = CalendarEntry::fingerprint($row);
            if (isset($stored[$key]) && $stored[$key]['fingerprint'] === $fingerprint) {
                continue;
            }
            $changed[$key]      = $row;
            $fingerprints[$key] = $fingerprint;
        }

        // A row that keeps its uid counts on from its own sequence.
        // Any other continues the uid's highest sequence anywhere,
        // its floor included (a uid whose rows were dropped while the
        // subject lived on: the trash, a due date cleared), read
        // before the stale rows go, since one of them may be the
        // last holder of that uid. The stale delete keeps their
        // highest as the uid's floor.
        $fresh = [];
        foreach ($changed as $key => $row) {
            if (isset($stored[$key]) && $stored[$key]['uid'] === $row['uid']) {
                continue;
            }
            if ($isNew && self::ownsUid($row, $id)) {
                continue;
            }
            $fresh[] = $row['uid'];
        }
        $highest = $fresh ? $repo->maxSequencesForUids($fresh) : [];

        $stale = [];
        foreach ($stored as $key => $row) {
            if (!isset($desired[$key])) {
                $stale[] = $row['id'];
            }
        }
        $deleted      = $stale ? $repo->deleteByIds($stale, true) : 0;
        $deleteFailed = $deleted === null;

        if (!$changed) {
            if ($deleteFailed) {
                throw new \RuntimeException('Calendar delete failed');
            }

            return $deleted;
        }

        $now  = current_time('mysql');
        $rows = [];
        foreach ($changed as $key => $row) {
            if (isset($stored[$key]) && $stored[$key]['uid'] === $row['uid']) {
                $sequence = $stored[$key]['sequence'] + 1;
            } else {
                $sequence = isset($highest[$row['uid']]) ? $highest[$row['uid']] + 1 : 0;
            }

            $rows[] = ['subject_model' => $model, 'subject_id' => $id]
                + $row
                + [
                    'sequence'    => $sequence,
                    'fingerprint' => $fingerprints[$key],
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ];
        }

        if (!$repo->upsertMany($rows)) {
            throw new \RuntimeException('Calendar write failed');
        }

        // The rows that moved are written; the stale ones still
        // stand, so the subject goes on the retry list all the same.
        if ($deleteFailed) {
            throw new \RuntimeException('Calendar delete failed');
        }

        return count($rows) + $deleted;
    }

    /**
     * The subject's declared entries, normalised and keyed by
     * entry_key. A malformed entry is logged and left out.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function declared(HasCalendarEntries $subject): array
    {
        $desired = [];

        foreach ($subject->calendarEntries() as $entry) {
            $row = is_array($entry) ? self::normalise($entry) : null;
            if ($row === null) {
                Log::debug(
                    '[CalendarReconciler] ' . get_class($subject) . '#' . (int) ($subject->id ?? 0)
                    . ': skipped an entry with no kind, no uid or a malformed time'
                );
                continue;
            }
            $desired[$row['entry_key']] = $row;
        }

        return $desired;
    }

    /**
     * Whether a declared row's uid is built from the subject's own
     * id, rather than inherited (a replacement visit carries its
     * chain root's).
     */
    private static function ownsUid(array $row, int $id): bool
    {
        return $row['uid'] === CalendarEntry::uid($row['kind'], $id, (int) $row['span_day']);
    }

    /**
     * reconcile() for callers that must not fail: a save, a restore,
     * a batch. A throw is logged and the subject goes on the retry
     * list, which ReconcileCalendar drains, instead of vanishing.
     *
     * @return int As reconcile(); 0 when it threw
     */
    public static function reconcileOrRetry(HasCalendarEntries $subject, bool $isNew = false): int
    {
        try {
            return self::reconcile($subject, $isNew);
        } catch (\Throwable $e) {
            $id = (int) ($subject->id ?? 0);
            Log::debug('[CalendarReconciler] ' . get_class($subject) . '#' . $id . ': ' . $e->getMessage());
            self::queueRetry(get_class($subject), $id);
            return 0;
        }
    }

    /**
     * Reconcile a batch. Each class's group is primed first when the
     * class defines a static primeCalendarBatch(array $subjects), so
     * a page of visits loads its services once, not once per visit.
     *
     * Then each PAGE_SIZE chunk of a group is reconciled as one diff
     * (reconcileChunk()): one read of the stored keys, one sequence
     * read, one delete and an upsert per PAGE_SIZE rows, rather than
     * reconcile()'s three statements per subject. The rebuild and
     * verify cursor runs here a page at a time, and a 1.1.0 rebuild
     * finds no stored rows for any subject, so that is the
     * difference between a few ticks and dozens.
     *
     * $loadedAt is the site time just before a caller that loaded
     * the subjects itself read them (a cursor page, a fan-out): a
     * save that reconciles one of them in between has already
     * written what it declares, and the copy loaded earlier must not
     * overwrite it. reconcileChunk() checks that just before it
     * writes.
     *
     * @param array<int, mixed> $subjects Anything not declaring
     *                                    entries is skipped.
     * @return int Subjects with at least one row written or deleted
     */
    public static function reconcileMany(array $subjects, ?string $loadedAt = null): int
    {
        $groups = [];
        foreach ($subjects as $subject) {
            if ($subject instanceof HasCalendarEntries && (int) ($subject->id ?? 0) > 0) {
                $groups[get_class($subject)][] = $subject;
            }
        }

        $changed = 0;
        foreach ($groups as $class => $group) {
            if (method_exists($class, 'primeCalendarBatch')) {
                try {
                    $class::primeCalendarBatch($group);
                } catch (\Throwable $e) {
                    // Priming only saves queries; each reconcile
                    // still loads what it needs.
                    Log::debug('[CalendarReconciler] priming ' . $class . ': ' . $e->getMessage());
                }
            }

            foreach (array_chunk($group, self::PAGE_SIZE) as $chunk) {
                $changed += self::reconcileChunk($class, $chunk, $loadedAt);
            }
        }

        return $changed;
    }

    /**
     * reconcile() for a chunk of one class's subjects, in the same
     * order: read the stored keys and the fresh uids' sequences,
     * delete the stale rows, then upsert the changed ones a PAGE_SIZE
     * at a time. A subject whose declaration throws goes on the retry
     * list, as in reconcileNew(). Two subjects declaring the same
     * fresh uid continue from a running maximum, so the second counts
     * on from the first. Should an upsert or the stale delete fail,
     * each subject with a row in it is reconciled on its own
     * (reconcileOrRetry()), which reads its rows again and queues it
     * for retry if that fails too.
     *
     * With $loadedAt (reconcileMany()), a subject saved, trashed or
     * deleted since, or whose rows were written since, is taken out
     * of the chunk just before the write (touchedSince()) and
     * reconciled again from a fresh load, or forgotten when it is
     * gone, so the declaration loaded earlier never overwrites what
     * that change wrote.
     *
     * @param HasCalendarEntries[] $chunk
     * @return int Subjects with at least one row written or deleted
     */
    private static function reconcileChunk(string $class, array $chunk, ?string $loadedAt = null): int
    {
        $repo = new CalendarEntryRepository();

        $desired = [];
        $byId    = [];
        foreach ($chunk as $subject) {
            $id = (int) $subject->id;

            try {
                $desired[$id] = self::declared($subject);
                $byId[$id]    = $subject;
            } catch (\Throwable $e) {
                Log::debug('[CalendarReconciler] ' . $class . '#' . $id . ': ' . $e->getMessage());
                self::queueRetry($class, $id);
            }
        }

        if ($byId === []) {
            return 0;
        }

        $stored = $repo->findKeysForSubjects($class, array_keys($byId));

        // The diff, per subject: what to write and what has gone.
        $changes = [];
        $fresh   = [];
        $stale   = [];
        $touched = [];
        foreach ($desired as $id => $rows) {
            $held = $stored[$id] ?? [];

            foreach ($rows as $key => $row) {
                $fingerprint = CalendarEntry::fingerprint($row);
                if (isset($held[$key]) && $held[$key]['fingerprint'] === $fingerprint) {
                    continue;
                }
                $keeps = isset($held[$key]) && $held[$key]['uid'] === $row['uid'];
                if (!$keeps) {
                    $fresh[] = $row['uid'];
                }
                $changes[] = [$id, $key, $row, $fingerprint, $keeps ? $held[$key]['sequence'] + 1 : null];
                $touched[$id] = true;
            }

            foreach ($held as $key => $row) {
                if (!isset($rows[$key])) {
                    $stale[$row['id']] = $id;
                    $touched[$id]      = true;
                }
            }
        }

        // Read before the stale rows go: one may be the last holder
        // of a uid whose sequence a fresh row continues.
        $highest = $fresh ? $repo->maxSequencesForUids($fresh) : [];

        // As late as can be: whatever changed since the load has
        // reconciled or forgotten itself, so it leaves the chunk.
        $recheck = $loadedAt !== null ? self::touchedSince($class, array_keys($byId), $loadedAt) : [];
        if ($recheck) {
            $changes = array_filter($changes, static fn (array $change): bool => !isset($recheck[$change[0]]));
            $stale   = array_filter($stale, static fn (int $id): bool => !isset($recheck[$id]));
            $touched = array_diff_key($touched, $recheck);
        }

        $failed = [];
        if ($stale && $repo->deleteByIds(array_keys($stale), true) === null) {
            foreach ($stale as $id) {
                $failed[$id] = true;
            }
        }

        $now     = current_time('mysql');
        $running = [];
        foreach (array_chunk($changes, self::PAGE_SIZE) as $page) {
            $rows = [];
            foreach ($page as [$id, $key, $row, $fingerprint, $sequence]) {
                if ($sequence === null) {
                    $sequence = max($running[$row['uid']] ?? -1, $highest[$row['uid']] ?? -1) + 1;
                    $running[$row['uid']] = $sequence;
                }

                $rows[] = ['subject_model' => $class, 'subject_id' => $id]
                    + $row
                    + [
                        'sequence'    => $sequence,
                        'fingerprint' => $fingerprint,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ];
            }

            if (!$repo->upsertMany($rows)) {
                foreach ($page as [$id]) {
                    $failed[$id] = true;
                }
            }
        }

        if ($failed) {
            Log::debug('[CalendarReconciler] a write or delete of ' . $class . ' rows failed; reconciling its subjects one at a time');
            foreach (array_keys($failed) as $id) {
                if ($loadedAt !== null) {
                    self::reconcileFresh($class, $id);
                } else {
                    self::reconcileOrRetry($byId[$id]);
                }
            }
        }

        foreach (array_keys($recheck) as $id) {
            self::reconcileFresh($class, $id);
        }

        return count($touched);
    }

    /**
     * The subjects of a chunk changed since $loadedAt, as id => true:
     * a row of theirs written by a reconcile, or their own row saved,
     * trashed or gone. Bounded above by now, so a timestamp the
     * database stamped by its own clock ahead of site time does not
     * read as a change; a false positive only costs a fresh load.
     *
     * @param int[] $ids
     * @return array<int, true>
     */
    private static function touchedSince(string $class, array $ids, string $loadedAt): array
    {
        $now  = current_time('mysql');
        $repo = new CalendarEntryRepository();

        try {
            $touched = $repo->subjectsWrittenBetween($class, $ids, $loadedAt, $now);

            $table = $class::repo()?->getTable();
            if ($table !== null) {
                $touched = array_merge($touched, $repo->subjectsChangedBetween($table, $ids, $loadedAt, $now));
            }
        } catch (\Throwable $e) {
            Log::debug('[CalendarReconciler] checking ' . $class . ' for changes: ' . $e->getMessage());
            return [];
        }

        return array_fill_keys($touched, true);
    }

    /**
     * Reconcile one subject as stored now, or forget it when it is
     * gone. find() returns a trashed row, which declares nothing, so
     * its rows go. Never throws: a failure goes on the retry list.
     */
    private static function reconcileFresh(string $class, int $id): void
    {
        try {
            $subject = $class::find($id);
        } catch (\Throwable $e) {
            Log::debug('[CalendarReconciler] reloading ' . $class . '#' . $id . ': ' . $e->getMessage());
            self::queueRetry($class, $id);
            return;
        }

        if ($subject instanceof HasCalendarEntries) {
            self::reconcileOrRetry($subject);
        } else {
            self::forget($class, [$id]);
        }
    }

    /**
     * Write the rows of subjects inserted in this request whose
     * per-save reconcile an AbstractModel::holdingReconciles() scope
     * held back: the generator's new visits. As reconcile() with
     * $isNew, nothing is read back but the sequence of a uid a
     * subject inherits, and the rows go out in one upsert per
     * PAGE_SIZE rows rather than a statement per subject. Each
     * class's group is primed first, as in reconcileMany(). A
     * subject whose declaration throws, or whose page fails to
     * write, goes on the retry list.
     *
     * @param array<int, mixed> $subjects Anything not declaring
     *                                    entries is skipped.
     * @return int Rows written
     */
    public static function reconcileNew(array $subjects): int
    {
        $groups = [];
        foreach ($subjects as $subject) {
            if ($subject instanceof HasCalendarEntries && (int) ($subject->id ?? 0) > 0) {
                $groups[get_class($subject)][] = $subject;
            }
        }

        $pending   = [];
        $inherited = [];

        foreach ($groups as $class => $group) {
            if (method_exists($class, 'primeCalendarBatch')) {
                try {
                    $class::primeCalendarBatch($group);
                } catch (\Throwable $e) {
                    Log::debug('[CalendarReconciler] priming ' . $class . ': ' . $e->getMessage());
                }
            }

            foreach ($group as $subject) {
                $id = (int) $subject->id;

                try {
                    $rows = self::declared($subject);
                } catch (\Throwable $e) {
                    Log::debug('[CalendarReconciler] ' . $class . '#' . $id . ': ' . $e->getMessage());
                    self::queueRetry($class, $id);
                    continue;
                }

                foreach ($rows as $row) {
                    if (!self::ownsUid($row, $id)) {
                        $inherited[] = $row['uid'];
                    }
                    $pending[] = [$class, $id, $row];
                }
            }
        }

        if (!$pending) {
            return 0;
        }

        $repo    = new CalendarEntryRepository();
        $highest = $inherited ? $repo->maxSequencesForUids($inherited) : [];
        $now     = current_time('mysql');
        $written = 0;

        foreach (array_chunk($pending, self::PAGE_SIZE) as $page) {
            $rows = [];
            foreach ($page as [$class, $id, $row]) {
                $rows[] = ['subject_model' => $class, 'subject_id' => $id]
                    + $row
                    + [
                        'sequence'    => isset($highest[$row['uid']]) ? $highest[$row['uid']] + 1 : 0,
                        'fingerprint' => CalendarEntry::fingerprint($row),
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ];
            }

            if ($repo->upsertMany($rows)) {
                $written += count($rows);
                continue;
            }

            Log::debug('[CalendarReconciler] a page of new subjects failed to write; queued for retry');
            $keys = [];
            foreach ($page as [$class, $id]) {
                $keys[$class . '#' . $id] = true;
            }
            self::addRetries(array_keys($keys));
        }

        return $written;
    }

    /**
     * Delete every row of the given subjects: a visit pruned by a
     * raw delete, a subject soft-deleted or hard-deleted.
     *
     * $permanent says the subjects are gone for good (forceDelete(),
     * a pruned visit, a retry whose subject no longer exists), so
     * their uids' sequence floors go too. Otherwise (the trash) each
     * uid keeps its highest sequence as a floor, and a restore
     * continues it rather than starting the uid again at 0 (Part 3).
     *
     * Its callers have already made their own write, so it never
     * throws: a failed delete puts the subjects on the retry list,
     * whose drain reconciles a trashed one (it declares nothing) and
     * forgets a gone one again, re-queued with a fresh stamp until
     * the delete goes through.
     *
     * @param int[] $subjectIds
     * @return int Rows deleted
     */
    public static function forget(string $subjectModel, array $subjectIds, bool $permanent = false): int
    {
        if ($subjectModel === '' || !$subjectIds) {
            return 0;
        }

        try {
            $deleted = (new CalendarEntryRepository())->forgetForSubject($subjectModel, $subjectIds, $permanent);
        } catch (\Throwable $e) {
            Log::debug('[CalendarReconciler] forgetting ' . $subjectModel . ': ' . $e->getMessage());
            $deleted = null;
        }

        if ($deleted !== null) {
            return $deleted;
        }

        $keys = [];
        foreach ($subjectIds as $id) {
            if ((int) $id > 0) {
                $keys[] = $subjectModel . '#' . (int) $id;
            }
        }

        if ($keys) {
            self::addRetries($keys);
        }

        return 0;
    }

    /**
     * Delete the rows of the subjects a parent's hard delete takes
     * with it by database cascade (maps(), cascades). $entryColumn is
     * the entry column naming the parent, the model's
     * $calendarParentColumn; any column but job_id or client_id
     * deletes nothing.
     *
     * @return int Rows deleted
     */
    public static function forgetChildren(string $entryColumn, int $parentId): int
    {
        $kinds = self::maps()['cascades'][$entryColumn] ?? null;

        if ($kinds === null || $parentId <= 0) {
            return 0;
        }

        // The children are gone with their parent, so a failure needs
        // no retry key: the daily orphan sweep deletes their rows.
        return (new CalendarEntryRepository())->forgetForParent($entryColumn, $parentId, $kinds) ?? 0;
    }

    /**
     * Re-declare the subjects a parent's hard delete left behind
     * with its key set to NULL (maps(), setNull), so their rows stop
     * naming a parent that is gone and the daily re-declare does not
     * count the change as drift. They are found by their rows, since
     * their own key no longer names the parent.
     *
     * Up to FANOUT_LIMIT subjects of a class are reconciled in this
     * request. Past it, a class with a job column (maps()) goes
     * on the rebuild cursor one job at a time, and any other subject
     * on the retry list.
     *
     * Called from forceDelete() once the delete has gone through, so
     * it never throws.
     */
    public static function redeclareSurvivors(string $entryColumn, int $parentId): void
    {
        $kinds = self::maps()['setNull'][$entryColumn] ?? null;

        if ($kinds === null || $parentId <= 0) {
            return;
        }

        try {
            $survivors = (new CalendarEntryRepository())->subjectsForParent($entryColumn, $parentId, $kinds);
        } catch (\Throwable $e) {
            Log::debug(
                '[CalendarReconciler] survivors of ' . $entryColumn . ' ' . $parentId . ': ' . $e->getMessage()
            );
            return;
        }

        $jobs    = [];
        $retries = [];

        // $subjects: subject id => the job id its rows carry, or 0.
        foreach ($survivors as $class => $subjects) {
            if (!self::isSubject($class)) {
                continue;
            }

            if (count($subjects) <= self::FANOUT_LIMIT) {
                try {
                    $loadedAt = current_time('mysql');
                    self::reconcileMany($class::repo()->findByIds(array_keys($subjects)), $loadedAt);
                    continue;
                } catch (\Throwable $e) {
                    Log::debug('[CalendarReconciler] re-declaring survivors of ' . $class . ': ' . $e->getMessage());
                }
            }

            $column = self::maps()['jobColumns'][$class] ?? '';

            foreach ($subjects as $subjectId => $jobId) {
                if ($column !== '' && $jobId > 0) {
                    $jobs[$class . '#' . $jobId] = self::job('rebuild', $class, $column, $jobId);
                } else {
                    $retries[] = $class . '#' . $subjectId;
                }
            }
        }

        if ($jobs) {
            self::queueJobs(array_values($jobs));
        }

        if ($retries) {
            self::addRetries($retries);
        }
    }

    /**
     * Re-declare the children of a parent whose change they inherit:
     * a service's visits ('service_id') when its time, duration, lead
     * or client moves, a job's tasks ('job_id') when its lead or
     * client does. $subjectColumn is the column on the subject's own
     * table.
     *
     * Up to FANOUT_LIMIT children are reconciled in this request.
     * Past it, a daily service's year of visits would not fit in a
     * save, so the parent goes on the rebuild cursor instead, and
     * one UPDATE first points the children's stored rows at the
     * job's current lead (readdressToJobLead()), so scope, which
     * reads those rows, does not follow the old lead until a tick
     * comes.
     *
     * Called from save(), so it never throws: a failure queues the
     * same rebuild.
     */
    public static function redeclareChildren(string $subjectModel, string $subjectColumn, int $parentId): void
    {
        if ($parentId <= 0 || $subjectColumn === '' || !self::isSubject($subjectModel)) {
            return;
        }

        try {
            $table = $subjectModel::repo()?->getTable();
            if ($table === null) {
                return;
            }

            $type  = self::typeOf($subjectModel);
            $repo  = new CalendarEntryRepository();
            $count = $repo->countSubjectRows($table, $subjectColumn, $parentId, $type);

            if ($count === 0) {
                return;
            }

            if ($count > self::FANOUT_LIMIT) {
                // Scope reads the stored rows, so until the cursor
                // re-declares them they are pointed at the job's lead
                // now: the former lead stops seeing the service in
                // lists and feeds, and the new one starts.
                $kind = self::maps()['leadKinds'][$subjectModel] ?? '';
                if ($kind !== '') {
                    $repo->readdressToJobLead($kind, $subjectModel, $parentId);
                }

                self::queueRebuild($subjectModel, $subjectColumn, $parentId);
                return;
            }

            $ids      = $repo->subjectIdsAfter($table, 0, self::FANOUT_LIMIT, $type, $subjectColumn, $parentId);
            $loadedAt = current_time('mysql');
            self::reconcileMany($subjectModel::repo()->findByIds($ids), $loadedAt);
        } catch (\Throwable $e) {
            Log::debug(
                '[CalendarReconciler] re-declaring ' . $subjectModel . ' by '
                . $subjectColumn . ' ' . $parentId . ': ' . $e->getMessage()
            );
            self::queueRebuild($subjectModel, $subjectColumn, $parentId);
        }
    }

    // -- Retry list

    /**
     * Put a subject on the retry list. Past RETRY_CAP keys the list
     * is dropped for one full rebuild, which covers it and more.
     */
    public static function queueRetry(string $subjectModel, int $subjectId): void
    {
        if ($subjectModel === '' || $subjectId <= 0) {
            return;
        }

        self::addRetries([$subjectModel . '#' . $subjectId]);
    }

    /**
     * Reconcile every subject on the retry list, until $deadline.
     * The list stays stored while it drains: the reconciles run from
     * a copy, and only once they are done are the handled keys taken
     * off, under the lock, each only while it still carries the
     * stamp the copy read. So a request that dies mid-drain loses
     * nothing, a key the deadline did not reach or that threw is
     * simply left for the next tick, and a key queued again
     * meanwhile (a fresh stamp) stays. A subject that no longer
     * exists is forgotten.
     *
     * @return int Subjects handled
     */
    public static function drainRetries(float $deadline): int
    {
        // An empty list costs no lock. A key written since this
        // request first read the option waits for the next tick.
        if (!get_option(self::RETRY_OPTION)) {
            return 0;
        }

        $map     = self::retryMap();
        $done    = [];
        $handled = 0;

        foreach ($map as $key => $stamp) {
            if (microtime(true) >= $deadline) {
                break;
            }

            [$class, $id] = array_pad(explode('#', $key, 2), 2, '');
            $id = (int) $id;

            if ($id <= 0 || !self::isSubject($class)) {
                Log::debug('[CalendarReconciler] dropped retry ' . $key . ': not a calendar subject');
                $done[$key] = $stamp;
                continue;
            }

            // A reconcile that throws again re-queues the key with a
            // fresh stamp, so taking the old one off leaves it queued.
            try {
                $subject = $class::find($id);
                if ($subject instanceof HasCalendarEntries) {
                    self::reconcileOrRetry($subject);
                } else {
                    self::forget($class, [$id], true);
                }
                $done[$key] = $stamp;
                $handled++;
            } catch (\Throwable $e) {
                Log::debug('[CalendarReconciler] retry ' . $key . ': ' . $e->getMessage());
            }
        }

        if ($done) {
            self::removeRetries($done);
        }

        return $handled;
    }

    /**
     * Merge keys into the retry list under the lock, each with a
     * fresh stamp. An overflow clears the list and queues a full
     * rebuild once the lock is released, since queueRebuild() takes
     * it too.
     *
     * @param string[] $keys
     */
    private static function addRetries(array $keys): void
    {
        if (!Lock::acquire(self::RETRY_LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug('[CalendarReconciler] retry lock busy; not queued: ' . implode(', ', $keys));
            return;
        }

        $overflow = false;

        try {
            $map   = self::retryMap();
            $stamp = uniqid('', true);

            foreach ($keys as $key) {
                $map[$key] = $stamp;
            }

            if (count($map) > self::RETRY_CAP) {
                delete_option(self::RETRY_OPTION);
                $overflow = true;
            } else {
                update_option(self::RETRY_OPTION, $map, false);
            }
        } finally {
            Lock::release(self::RETRY_LOCK);
        }

        if ($overflow) {
            Log::debug(
                '[CalendarReconciler] retry list passed ' . self::RETRY_CAP . ' subjects; queued a full rebuild'
            );
            self::queueRebuild();
        }
    }

    /**
     * Take handled keys off the retry list, each only while it
     * still carries the stamp the drain read. A busy lock leaves
     * them on it, and the next tick handles them again.
     *
     * @param array<string, string> $done key => stamp
     */
    private static function removeRetries(array $done): void
    {
        if (!Lock::acquire(self::RETRY_LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug('[CalendarReconciler] retry lock busy; handled retries stay queued for the next tick');
            return;
        }

        try {
            $map = self::retryMap();

            foreach ($done as $key => $stamp) {
                if (isset($map[$key]) && $map[$key] === $stamp) {
                    unset($map[$key]);
                }
            }

            if ($map) {
                update_option(self::RETRY_OPTION, $map, false);
            } else {
                delete_option(self::RETRY_OPTION);
            }
        } finally {
            Lock::release(self::RETRY_LOCK);
        }
    }

    /**
     * The retry list as stored now, key => stamp. Called under the
     * lock, except for the drain's copy, which a stamp check settles.
     *
     * @return array<string, string>
     */
    private static function retryMap(): array
    {
        $stored = self::freshOption(self::RETRY_OPTION);
        $map    = [];

        foreach (is_array($stored) ? $stored : [] as $key => $stamp) {
            if (is_string($key) && $key !== '') {
                $map[$key] = is_scalar($stamp) ? (string) $stamp : '';
            }
        }

        return $map;
    }

    // -- Rebuild cursor

    /**
     * Queue a rebuild: re-declare every subject of a class, or only
     * the children of one parent when a column and parent are given.
     * With no model, one full rebuild per subject class this build
     * carries, each class first seeded: a 'seed' job re-declares what
     * is dated around today (the daily re-declare's range), so the
     * days people look at fill within a few ticks, and the rebuild
     * then walks every row by id for the rest (re-declaring a seeded
     * subject again changes nothing). See queueJobs() for where they
     * land on the cursor.
     */
    public static function queueRebuild(string $subjectModel = '', string $subjectColumn = '', int $parentId = 0): void
    {
        $jobs = [];

        if ($subjectModel === '') {
            $classes = array_filter(array_keys(self::subjects()), 'class_exists');

            foreach ($classes as $class) {
                $jobs[] = self::job('seed', $class);
            }
            foreach ($classes as $class) {
                $jobs[] = self::job('rebuild', $class);
            }
        } elseif (isset(self::subjects()[$subjectModel])) {
            $jobs[] = self::job('rebuild', $subjectModel, $subjectColumn, $parentId);
        } else {
            Log::debug('[CalendarReconciler] no rebuild for ' . $subjectModel . ': not a calendar subject');
            return;
        }

        self::queueJobs($jobs);
    }

    /**
     * Put rebuild jobs on the cursor under the lock. A new job goes
     * ahead of the daily pass, even one already running, so a
     * parent change made mid-pass is not left waiting behind it and
     * its children are not re-declared first by the verify, which
     * would count them as drift. A job already queued keeps its
     * place, its cursor reset to the start and its generation moved
     * on, so a page of it in flight cannot write back progress made
     * from data read before this change (savePage()).
     *
     * @param array<int, array> $jobs Built by job()
     */
    private static function queueJobs(array $jobs): void
    {
        if (!Lock::acquire(self::RETRY_LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug(
                '[CalendarReconciler] retry lock busy; rebuild of '
                . implode(', ', array_unique(array_column($jobs, 'model'))) . ' not queued'
            );
            return;
        }

        try {
            $list = self::jobList();

            foreach ($jobs as $job) {
                $at = self::jobIndex($list, $job);

                if ($at !== null) {
                    $list[$at]['after'] = 0;
                    $list[$at]['gen']++;
                    continue;
                }

                $daily = count($list);
                foreach ($list as $i => $queued) {
                    if (in_array($queued['phase'], self::DAILY_PHASES, true)) {
                        $daily = $i;
                        break;
                    }
                }

                array_splice($list, $daily, 0, [$job]);
            }

            self::saveJobs($list);
        } finally {
            Lock::release(self::RETRY_LOCK);
        }
    }

    /**
     * Start the day's pass once per site-local day: an orphan sweep
     * and a re-declare per subject class, then the drift count. An
     * earlier day's pass still on the cursor is replaced, so its
     * drift job never reports half a count. The last count and its
     * time stay until the new pass finishes.
     *
     * @return bool Whether a pass was started
     */
    public static function startDailyPass(): bool
    {
        $today = current_time('Y-m-d');

        if (self::driftState(false)['day'] === $today) {
            return false;
        }

        if (!Lock::acquire(self::RETRY_LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug('[CalendarReconciler] retry lock busy; the daily pass waits for the next tick');
            return false;
        }

        try {
            $drift = self::driftState(true);
            if ($drift['day'] === $today) {
                return false;
            }

            $list = array_values(array_filter(
                self::jobList(),
                fn (array $job): bool => !in_array($job['phase'], self::DAILY_PHASES, true)
            ));

            foreach (array_keys(self::subjects()) as $class) {
                if (class_exists($class)) {
                    $list[] = self::job('orphans', $class);
                    $list[] = self::job('verify', $class);
                }
            }
            $list[] = self::job('drift');

            self::saveJobs($list);

            $drift['day']     = $today;
            $drift['running'] = 0;
            update_option(self::DRIFT_OPTION, $drift, false);
        } finally {
            Lock::release(self::RETRY_LOCK);
        }

        return true;
    }

    /**
     * Whether the cursor holds any job: ReconcileCalendar is then due
     * on every scheduler tick rather than every five minutes, so an
     * upgrade's rebuild drains in a fraction of the time.
     */
    public static function hasQueuedJobs(): bool
    {
        return (bool) get_option(self::REBUILD_OPTION);
    }

    /**
     * Run one page of the job at the head of the cursor: rebuilds
     * first, since queueJobs() puts them ahead of the daily pass,
     * then the daily jobs in order.
     *
     *   seed     re-declares the next PAGE_SIZE subjects dated as
     *            verify reads them, ahead of a full rebuild, and
     *            counts nothing as drift
     *   rebuild  re-declares the next PAGE_SIZE subjects by id
     *   orphans  deletes up to PAGE_SIZE rows whose subject is gone,
     *            counted as drift
     *   verify   re-declares the next PAGE_SIZE subjects dated
     *            today-7 to today+30 (or spanning it, a span kind),
     *            counting those that changed as drift
     *   drift    stores the day's count
     *
     * The page runs outside the lock, and its progress is written
     * back under it only while the job's cursor and generation still
     * stand where the page began, so a rebuild queued again meanwhile
     * starts over rather than skipping ahead or being removed. A job
     * is removed once a page comes back short.
     *
     * @return array{phase: string, model: string, reconciled: int, changed: int, removed: int}|null
     *         Null when the cursor is empty or its lock is busy
     */
    public static function runRebuildPage(): ?array
    {
        if (!get_option(self::REBUILD_OPTION)) {
            return null;
        }

        $job = self::headJob();
        if ($job === null) {
            return null;
        }

        $page = self::runPage($job);
        self::savePage($job, $page);

        return [
            'phase'      => $job['phase'],
            'model'      => $job['model'],
            'reconciled' => $page['reconciled'],
            'changed'    => $page['changed'],
            'removed'    => $page['removed'],
        ];
    }

    /**
     * The first runnable job, dropping any ahead of it whose class
     * this build does not carry. Null when none is left.
     */
    private static function headJob(): ?array
    {
        if (!Lock::acquire(self::RETRY_LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug('[CalendarReconciler] retry lock busy; the rebuild cursor waits for the next tick');
            return null;
        }

        try {
            $list    = self::jobList();
            $dropped = false;

            while ($list && $list[0]['phase'] !== 'drift' && !self::isSubject($list[0]['model'])) {
                Log::debug(
                    '[CalendarReconciler] dropped a ' . $list[0]['phase'] . ' job for '
                    . $list[0]['model'] . ': not a calendar subject'
                );
                array_shift($list);
                $dropped = true;
            }

            if ($dropped) {
                self::saveJobs($list);
            }

            return $list[0] ?? null;
        } finally {
            Lock::release(self::RETRY_LOCK);
        }
    }

    /**
     * One page of a job, outside the lock.
     *
     * @return array{after: int, done: bool, reconciled: int, changed: int, removed: int}
     */
    private static function runPage(array $job): array
    {
        $page = ['after' => $job['after'], 'done' => true, 'reconciled' => 0, 'changed' => 0, 'removed' => 0];

        if ($job['phase'] === 'drift') {
            return $page;
        }

        $class = $job['model'];
        $table = $class::repo()?->getTable();

        if ($table === null) {
            return $page;
        }

        $type = self::typeOf($class);
        $repo = new CalendarEntryRepository();

        if ($job['phase'] === 'orphans') {
            $ids     = $repo->orphanIds($class, $table, self::PAGE_SIZE);
            $removed = $ids ? $repo->deleteByIds($ids) : 0;

            // The sequence floors whose subject is gone go the same
            // way: a trashed child its parent's cascade took, a
            // clear that failed.
            $floors  = $repo->orphanSequenceUids($class, $table, self::PAGE_SIZE);
            $cleared = $floors ? $repo->clearSequenceUids($floors) : 0;

            // A failed delete ends the sweep for today rather than
            // reading the same page again; tomorrow's sweep retries.
            $page['removed'] = (int) $removed;
            $page['done']    = ($removed === null || count($ids) < self::PAGE_SIZE)
                && ($cleared === null || count($floors) < self::PAGE_SIZE);

            return $page;
        }

        if ($job['phase'] === 'verify' || $job['phase'] === 'seed') {
            [$from, $to] = self::verifyRange();
            $ids = $repo->subjectIdsDatedBetween(
                $class,
                $table,
                self::subjects()[$class],
                $from,
                $to,
                $job['after'],
                self::PAGE_SIZE,
                $type,
                self::maps()['spans'][$class] ?? []
            );
        } else {
            $ids = $repo->subjectIdsAfter(
                $table, $job['after'], self::PAGE_SIZE, $type, $job['column'], $job['parent']
            );
        }

        $loadedAt = current_time('mysql');
        $subjects = $ids ? $class::repo()->findByIds($ids) : [];

        $page['after']      = $ids ? max($ids) : $job['after'];
        $page['done']       = count($ids) < self::PAGE_SIZE;
        $page['reconciled'] = count($subjects);
        $page['changed']    = self::reconcileMany($subjects, $loadedAt);

        return $page;
    }

    /**
     * Write a page's progress and drift back under the lock. The
     * drift is counted whatever happened to the job meanwhile: the
     * rows were fixed either way.
     */
    private static function savePage(array $job, array $page): void
    {
        if (!Lock::acquire(self::RETRY_LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug('[CalendarReconciler] retry lock busy; a ' . $job['phase'] . ' page will run again');
            return;
        }

        try {
            $list = self::jobList();
            $at   = self::jobIndex($list, $job);

            if ($at !== null
                && $list[$at]['after'] === $job['after']
                && $list[$at]['gen'] === $job['gen']
            ) {
                if ($page['done']) {
                    array_splice($list, $at, 1);
                } else {
                    $list[$at]['after'] = $page['after'];
                }
                self::saveJobs($list);
            }

            $found = match ($job['phase']) {
                'orphans' => $page['removed'],
                'verify'  => $page['changed'],
                default   => 0,
            };

            if ($found > 0 || $job['phase'] === 'drift') {
                $drift = self::driftState(true);
                $drift['running'] += $found;

                if ($job['phase'] === 'drift') {
                    $drift['count'] = $drift['running'];
                    $drift['at']    = current_time('mysql');
                }

                update_option(self::DRIFT_OPTION, $drift, false);
            }
        } finally {
            Lock::release(self::RETRY_LOCK);
        }
    }

    /**
     * The cursor as stored now, with malformed jobs dropped. Called
     * under the lock.
     *
     * @return array<int, array{phase: string, model: string, column: string, parent: int, after: int, gen: int}>
     */
    private static function jobList(): array
    {
        $stored = self::freshOption(self::REBUILD_OPTION);
        $list   = [];

        foreach (is_array($stored) ? $stored : [] as $job) {
            if (!is_array($job) || !in_array($job['phase'] ?? null, self::PHASES, true)) {
                continue;
            }

            $list[] = self::job(
                (string) $job['phase'],
                (string) ($job['model'] ?? ''),
                (string) ($job['column'] ?? ''),
                (int) ($job['parent'] ?? 0),
                (int) ($job['after'] ?? 0),
                (int) ($job['gen'] ?? 0)
            );
        }

        return $list;
    }

    private static function saveJobs(array $list): void
    {
        $list = array_values($list);

        if ($list) {
            update_option(self::REBUILD_OPTION, $list, false);
        } else {
            delete_option(self::REBUILD_OPTION);
        }
    }

    /**
     * One cursor job. 'gen' counts the times it was queued again
     * while on the cursor, so a page can tell a restart from no
     * change when both leave 'after' at 0.
     */
    private static function job(
        string $phase,
        string $model = '',
        string $column = '',
        int $parent = 0,
        int $after = 0,
        int $gen = 0
    ): array {
        return [
            'phase'  => $phase,
            'model'  => $model,
            'column' => $column,
            'parent' => $parent,
            'after'  => $after,
            'gen'    => $gen,
        ];
    }

    /** Position of the job with the same phase, model, column and parent. */
    private static function jobIndex(array $list, array $job): ?int
    {
        foreach ($list as $i => $queued) {
            if ($queued['phase'] === $job['phase']
                && $queued['model'] === $job['model']
                && $queued['column'] === $job['column']
                && $queued['parent'] === $job['parent']
            ) {
                return $i;
            }
        }

        return null;
    }

    /**
     * The daily re-declare's inclusive date range, site-local.
     *
     * @return array{0: string, 1: string}
     */
    private static function verifyRange(): array
    {
        $today = new DateTimeImmutable(current_time('Y-m-d'), new DateTimeZone('UTC'));

        return [
            $today->modify('-' . self::VERIFY_DAYS_BEFORE . ' days')->format('Y-m-d'),
            $today->modify('+' . self::VERIFY_DAYS_AFTER . ' days')->format('Y-m-d'),
        ];
    }

    // -- Drift

    /**
     * The last drift count for a status line or a bug report: the
     * subjects the daily pass found out of step, or 'Not checked yet'
     * before the first pass finishes. Anything but 0 is a bug.
     */
    public static function driftLine(): string
    {
        $drift = self::driftState(false);

        if ($drift['at'] === '') {
            return 'Not checked yet';
        }

        return $drift['count'] . ' (checked ' . $drift['at'] . ')';
    }

    /**
     * @return array{day: string, running: int, count: int, at: string}
     */
    private static function driftState(bool $fresh): array
    {
        $stored = $fresh ? self::freshOption(self::DRIFT_OPTION) : get_option(self::DRIFT_OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'day'     => is_string($stored['day'] ?? null) ? $stored['day'] : '',
            'running' => (int) ($stored['running'] ?? 0),
            'count'   => (int) ($stored['count'] ?? 0),
            'at'      => is_string($stored['at'] ?? null) ? $stored['at'] : '',
        ];
    }

    // -- Helpers

    /**
     * An option as stored now, not as this request first read it.
     * get_option() answers from the object cache, and a tick that
     * runs for seconds can hold a copy another request has replaced
     * since; a read-modify-write from that copy would undo the other
     * request's change, lock or no lock. Called under the lock.
     */
    private static function freshOption(string $name): mixed
    {
        wp_cache_delete($name, 'options');

        $missing = wp_cache_get('notoptions', 'options');
        if (is_array($missing) && isset($missing[$name])) {
            unset($missing[$name]);
            wp_cache_set('notoptions', $missing, 'options');
        }

        return get_option($name, []);
    }

    /**
     * Cast a declared entry to the stored types, or null when it
     * lacks a kind, a uid, or a well-formed start or end. Ids of
     * zero or less and an empty status are stored as NULL.
     */
    private static function normalise(array $entry): ?array
    {
        $kind     = trim((string) ($entry['kind'] ?? ''));
        $uid      = trim((string) ($entry['uid'] ?? ''));
        $startsAt = (string) ($entry['starts_at'] ?? '');
        $endsAt   = (string) ($entry['ends_at'] ?? '');

        if ($kind === '' || $uid === '' || !self::isDateTime($startsAt) || !self::isDateTime($endsAt)) {
            return null;
        }

        $key    = trim((string) ($entry['entry_key'] ?? ''));
        $status = trim((string) ($entry['status'] ?? ''));

        return [
            'entry_key'    => $key !== '' ? $key : CalendarEntry::ENTRY_MAIN,
            'kind'         => $kind,
            'status'       => $status !== '' ? $status : null,
            'user_id'      => self::idOrNull($entry['user_id'] ?? null),
            'lead_user_id' => self::idOrNull($entry['lead_user_id'] ?? null),
            'client_id'    => self::idOrNull($entry['client_id'] ?? null),
            'job_id'       => self::idOrNull($entry['job_id'] ?? null),
            'starts_at'    => $startsAt,
            'ends_at'      => $endsAt,
            'all_day'      => empty($entry['all_day']) ? 0 : 1,
            'blocks_time'  => empty($entry['blocks_time']) ? 0 : 1,
            'span_day'     => max(1, (int) ($entry['span_day'] ?? 1)),
            'span_days'    => max(1, (int) ($entry['span_days'] ?? 1)),
            'uid'          => $uid,
        ];
    }

    private static function idOrNull(mixed $value): ?int
    {
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    private static function isDateTime(string $value): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));

        return $parsed !== false && $parsed->format('Y-m-d H:i:s') === $value;
    }

    /** A class this build carries and subjects() lists. */
    private static function isSubject(string $class): bool
    {
        return isset(self::subjects()[$class]) && class_exists($class);
    }

    /** The STI type a subject's shared table is narrowed by, or ''. */
    private static function typeOf(string $class): string
    {
        return defined($class . '::TYPE') ? (string) constant($class . '::TYPE') : '';
    }
}
