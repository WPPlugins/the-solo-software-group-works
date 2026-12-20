<?php
// src/Repository/MessageQueueRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Utils\Log;

/**
 * Message queue repository.
 *
 * Worker plumbing (readyToSend, lease, leaseRetry, retryable,
 * reclaimStaleLeases), reconciler lookups, bulk insertion,
 * bulk-send lookups, cancellation, and revival.
 *
 * The Logs hub Queue tab paginates through findPaginated /
 * countFiltered; both run scopeForViewMode, which here scopes
 * to pending rows only -- the messages still waiting to send.
 * Worker and reconciler lookups build their own queries and
 * are unaffected. The queue table has no deleted_at or draft
 * columns, so the default view-mode scoping does not apply.
 *
 * countSentBySubject is request-scoped memoized so tiered
 * escalation lookups avoid duplicate queries per save.
 */
final class MessageQueueRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_message_queue';
    protected ?string $modelClass = MessageQueue::class;

    /** @var array<string, int> */
    private static array $sentCountMemo = [];

    /**
     * What the worker's walk reads of a row: which row it is, what it
     * would send and where the walk stands. The content stays in the
     * table. A run may step past hundreds of rows the hourly limit
     * holds (MAIL.md, Pacing), and the worker reads a row whole once
     * it has leased it. batch_key says whether the row is a send to a
     * list (MessageQueue::isListSend()).
     */
    private const WALK_COLUMNS = 'id, message_slug, context_json, batch_key, scheduled_for, created_at';

    /** Rows a page when the walk only counts. */
    private const COUNT_PAGE = 500;

    /**
     * Pending rows whose scheduled_for has passed, oldest first,
     * notifier and literal rows alike, each with WALK_COLUMNS and no
     * more. $after is the row the page before ended on: a run walks
     * the list once, so a row it leaves pending is passed, and not
     * met again at the head of the next page. $lists true keeps the
     * rows of sends to a list, false every other row, and null both
     * (MAIL.md, Pacing, decision 126).
     *
     * @return MessageQueue[]
     */
    public function readyToSend(int $limit = 50, ?MessageQueue $after = null, ?bool $lists = null): array
    {
        $query = $this->walk('scheduled_for', $limit, $after)
            ->filter('status', 'pending')
            ->wherePrepared('scheduled_for <= %s', current_time('mysql'));

        return $this->execute($lists === null ? $query : $this->ofLists($query, $lists));
    }

    /**
     * How many pending rows whose time has come would send an email:
     * what the hour is holding while the automatic mailbox has no
     * room, or, with $lists true, the rows of sends to a list it
     * holds while only the part of the hour a list leaves to every
     * other email is left (MAIL.md, Pacing). Counted over the
     * worker's own walk by the rule the worker holds a row by, so the
     * Queue tab and the worker never disagree.
     */
    public function countDueEmails(?bool $lists = null): int
    {
        $count = 0;
        $after = null;

        do {
            $rows = $this->readyToSend(self::COUNT_PAGE, $after, $lists);

            foreach ($rows as $row) {
                $after = $row;
                $count += $row->sendsEmail() ? 1 : 0;
            }
        } while (count($rows) === self::COUNT_PAGE);

        return $count;
    }

    /**
     * Atomic lease: flip pending -> processing and stamp the
     * lease time. Returns true when this caller owns the lease.
     * Raw SQL required for atomic status check + flip.
     */
    public function lease(int $id): bool
    {
        $affected = $this->quietly(fn (): mixed => $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET status = 'processing',
                     leased_at = %s
                 WHERE id = %d
                   AND status = 'pending'",
                $this->table,
                current_time('mysql'),
                $id
            )
        ));

        return (int) $affected === 1;
    }

    /**
     * Atomic lease for a retry: claim a failed row within its
     * attempt ceiling and stamp the lease time. Raw SQL
     * required for atomic status + attempts check.
     */
    public function leaseRetry(int $id): bool
    {
        $affected = $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET status = 'processing',
                     leased_at = %s
                 WHERE id = %d
                   AND status = 'failed'
                   AND attempts < max_attempts",
                $this->table,
                current_time('mysql'),
                $id
            )
        );

        return (int) $affected === 1;
    }

    /**
     * Failed rows still within their retry ceiling, oldest first,
     * each with WALK_COLUMNS and walked as readyToSend() is. A run
     * so meets a row once, and a row that fails again waits for the
     * next run instead of spending its attempts in this one.
     *
     * @return MessageQueue[]
     */
    public function retryable(int $limit = 25, ?MessageQueue $after = null): array
    {
        return $this->execute(
            $this->walk('created_at', $limit, $after)
                ->filter('status', 'failed')
                ->where('attempts < max_attempts')
        );
    }

    /**
     * A walk narrowed to the rows of sends to a list, or to every
     * other row: by the kind its batch key starts with
     * (MessageQueue::LIST_KINDS, BulkMessageScheduler::batchKey()).
     * SUBSTR, where LIKE would read the kinds' underscores as
     * wildcards.
     */
    private function ofLists(QueryBuilder $query, bool $lists): QueryBuilder
    {
        $kinds = [];
        $args  = [];

        foreach (MessageQueue::LIST_KINDS as $kind) {
            $kinds[] = 'SUBSTR(batch_key, 1, %d) = %s';
            $args[]  = strlen($kind) + 1;
            $args[]  = $kind . ':';
        }

        $any = '(' . implode(' OR ', $kinds) . ')';

        return $lists
            ? $query->wherePrepared($any, ...$args)
            : $query->wherePrepared('(batch_key IS NULL OR NOT ' . $any . ')', ...$args);
    }

    /**
     * One page of the worker's walk: in the order of a date column
     * and then of id, which no two rows share, starting after the
     * row the page before ended on.
     */
    private function walk(string $column, int $limit, ?MessageQueue $after): QueryBuilder
    {
        $query = $this->query()
            ->select(self::WALK_COLUMNS)
            ->sortBy($column, 'ASC')
            ->thenBy('id', 'ASC')
            ->limit($limit);

        if ($after !== null) {
            $at = (string) $after->$column;

            $query->wherePrepared('(%i > %s OR (%i = %s AND id > %d))', $column, $at, $column, $at, (int) $after->id);
        }

        return $query;
    }

    /**
     * Reclaim leases orphaned by a crashed or timed-out tick.
     * A processing row whose lease is older than the timeout is
     * recorded as a failed attempt (attempts incremented) so the
     * normal retry path re-sends it, or retires it once attempts
     * are spent. Same time basis as lease() (WP local), and an
     * atomic status guard. Raw SQL required for the compound
     * condition and the in-place increment.
     *
     * Note: if the original send completed but the status write
     * was lost, the retry will double-send. The timeout is set
     * well beyond any real send to make that vanishingly rare.
     *
     * @return int Rows reclaimed
     */
    public function reclaimStaleLeases(int $olderThanMinutes): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - ($olderThanMinutes * 60));

        $affected = $this->quietly(fn (): mixed => $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET status = 'failed',
                     attempts = attempts + 1,
                     error_message = 'Lease expired before completion'
                 WHERE status = 'processing'
                   AND leased_at IS NOT NULL
                   AND leased_at < %s",
                $this->table,
                $cutoff
            )
        ));

        if ((int) $affected > 0) {
            self::bustMemo();
            return (int) $affected;
        }

        return 0;
    }

    /**
     * Bulk-insert prepared queue rows in a single statement.
     * Every row must share the same column set. NULL values
     * are written as SQL NULL.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return int Rows inserted
     */
    public function insertMany(array $rows): int
    {
        if (empty($rows)) {
            return 0;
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

        // The table and each column name are bound as identifiers,
        // so a batch of all-NULL cells still has params to prepare.
        $sql = 'INSERT INTO %i (' . $colList . ') VALUES '
             . implode(', ', $tuples);

        $result = $this->db->query($this->db->prepare(
            $sql,
            array_merge([$this->table], $columns, $values)
        ));

        if ($result === false) {
            Log::debug(
                '[MessageQueueRepository::insertMany] insert failed: '
                . $this->db->last_error
            );
            return 0;
        }

        return (int) $result;
    }

    /**
     * Open (pending) rows for a subject. Used by the
     * reconciler to diff desired vs open.
     *
     * Scoped to reconciler-owned rows: the diff drives a cancel
     * pass, and an unscoped read would let it cancel a bulk-send
     * row that happens to share the subject.
     *
     * @return MessageQueue[]
     */
    public function findOpenBySubject(string $class, int $id): array
    {
        return $this->execute(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'pending')
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
        );
    }

    /**
     * Sent rows for a subject, reconciler-owned only. The
     * reconciler dedups desired entries against these so a
     * one-shot schedule fires once:
     * after it sends, the row is no longer open, but its key
     * still matches a sent row, so it is not re-created. Bounded
     * by retention pruning. Tiered schedules are unaffected --
     * each tier carries a distinct scheduled_for.
     *
     * @return MessageQueue[]
     */
    public function findSentBySubject(string $class, int $id): array
    {
        return $this->execute(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'sent')
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
        );
    }

    /**
     * Cancelled rows for a subject, reconciler-owned only, whatever
     * cancelled them. Each still holds its key in uq_message, so the
     * reconciler counts every one as present and never inserts
     * beside it (the insert would collide). It revives only a row
     * the schedule itself retired, stamped CANCEL_SUPERSEDED; one
     * cancelled by hand or refused by a gate carries no stamp, so
     * its cancel holds. Bounded by retention pruning.
     *
     * @return MessageQueue[]
     */
    public function findCancelledBySubject(string $class, int $id): array
    {
        return $this->execute(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'cancelled')
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
        );
    }

    /**
     * Rows for a subject the worker still holds, reconciler-owned
     * only: one leased mid-send (processing) and one that failed
     * (status failed, in or past its retry ceiling). Each holds its
     * key in uq_message, so the reconciler counts them as present
     * rather than inserting a row that would collide.
     *
     * @return MessageQueue[]
     */
    public function findHeldBySubject(string $class, int $id): array
    {
        return $this->execute(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->where("status IN ('processing', 'failed')")
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
        );
    }

    /**
     * The four row sets ScheduleReconciler reads for a subject
     * (findOpenBySubject(), findSentBySubject(),
     * findCancelledBySubject(), findHeldBySubject()), for many
     * subjects of one class in one query, keyed by subject id and
     * then 'open', 'sent', 'cancelled' and 'held'. Reconciler-owned
     * rows only; every cancelled row counts, whatever its reason, as
     * findCancelledBySubject() reads.
     *
     * @param int[] $ids
     * @return array<int, array<string, MessageQueue[]>>
     */
    public function reconcilerRowsBySubjects(string $class, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn(int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = $this->execute(
            $this->query()
                ->filter('subject_model', $class)
                ->wherePrepared(
                    'subject_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')',
                    ...$ids
                )
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
                ->sortBy('id', 'ASC')
        );

        $grouped = [];

        foreach ($rows as $row) {
            $bucket = match ((string) $row->status) {
                'pending'                => 'open',
                'sent'                   => 'sent',
                'processing', 'failed'   => 'held',
                'cancelled'              => 'cancelled',
                default                  => null,
            };

            if ($bucket !== null) {
                $grouped[(int) $row->subject_id][$bucket][] = $row;
            }
        }

        return $grouped;
    }

    /**
     * Retire a failed row the schedule no longer wants while it is
     * still within its retry ceiling: cancelled and stamped
     * CANCEL_SUPERSEDED, as the reconciler's cancel pass stamps a
     * pending row, so a later reconcile that wants its key again
     * revives it. Left failed, the retry loop would deliver it
     * anyway (a reminder to someone no longer on the visit).
     *
     * Atomic on the retry state, mirroring leaseRetry(), so a row
     * the worker has leased since, or one that ran out of attempts,
     * is left alone. A failed row past its ceiling is terminal, like
     * a sent one, and keeps its error for the Queue tab.
     */
    public function retireRetryable(int $id): bool
    {
        $affected = $this->executeUpdate(
            $this->query()
                ->filter('id', $id)
                ->filter('status', 'failed')
                ->where('attempts < max_attempts'),
            [
                'status'        => 'cancelled',
                'error_message' => MessageQueue::CANCEL_SUPERSEDED,
            ]
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected === 1;
    }

    /**
     * Put a cancelled row back in line: pending, attempts reset,
     * the error and both timestamps cleared, and its context and
     * gate refreshed from $fields (only context_json, gate_class
     * and gate_method are taken). Returns true when this call
     * flipped it.
     *
     * Reviving beats inserting because uq_message leaves status out
     * of the key: a cancelled row still holds its key, so a fresh
     * insert for the same message collides and is dropped.
     *
     * Atomic on status = 'cancelled', mirroring cancelIfPending(),
     * so a row another request already revived, or one a worker
     * has touched since, is left alone.
     */
    public function revive(int $id, array $fields): bool
    {
        $fields = array_intersect_key(
            $fields,
            array_flip(['context_json', 'gate_class', 'gate_method'])
        );

        $affected = $this->executeUpdate(
            $this->query()
                ->filter('id', $id)
                ->filter('status', 'cancelled'),
            array_merge($fields, [
                'status'        => 'pending',
                'attempts'      => 0,
                'error_message' => null,
                'leased_at'     => null,
                'sent_at'       => null,
            ])
        );

        return $affected === 1;
    }

    /**
     * Earliest pending scheduled_for per subject, for a set
     * of subject IDs. One query for a whole list page.
     * GROUP BY requires raw SQL.
     *
     * @param int[] $subjectIds
     * @return array<int, string> subject_id -> MySQL datetime
     */
    public function findEarliestPendingBySubjectIds(
        string $subjectClass,
        array $subjectIds
    ): array {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $subjectIds),
            fn($i) => $i > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT subject_id, MIN(scheduled_for) AS next_send
                 FROM %i
                 WHERE subject_model = %s
                   AND subject_id IN ({$placeholders})
                   AND status = 'pending'
                 GROUP BY subject_id",
                $this->table,
                $subjectClass,
                ...$ids
            ),
            ARRAY_A
        );

        $map = [];
        foreach ($rows ?: [] as $row) {
            $map[(int) $row['subject_id']] = (string) $row['next_send'];
        }

        return $map;
    }

    /**
     * Cancel every pending row for a subject. Called from the
     * delete cascade, bulk-send rescheduling and the assistant's
     * cancel tool. $reason is recorded as error_message when given;
     * the cascade passes MessageQueue::CANCEL_SUPERSEDED so a later
     * reconcile can revive what it cancelled, and every other caller
     * leaves it null so its cancel holds.
     *
     * @return int Rows affected
     */
    public function cancelForSubject(string $class, int $id, ?string $reason = null): int
    {
        $data = ['status' => 'cancelled'];
        if ($reason !== null) {
            $data['error_message'] = $reason;
        }

        $affected = $this->executeUpdate(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'pending'),
            $data
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * cancelForSubject() for many subjects of one class: one UPDATE
     * per 200 ids rather than one per subject, for a bulk removal
     * that retires a year of a daily service's visits.
     *
     * @param int[] $ids
     * @return int Rows affected
     */
    public function cancelForSubjects(string $class, array $ids, ?string $reason = null): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($class === '' || $ids === []) {
            return 0;
        }

        $data = ['status' => 'cancelled'];
        if ($reason !== null) {
            $data['error_message'] = $reason;
        }

        $affected = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '%d'));

            $affected += $this->executeUpdate(
                $this->query()
                    ->filter('subject_model', $class)
                    ->filter('status', 'pending')
                    ->wherePrepared("subject_id IN ({$placeholders})", ...$chunk),
                $data
            );
        }

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * Retire the reconciler's rows addressed to one recipient for
     * the given messages about one subject class, in one UPDATE:
     * pending rows, and failed rows still under their retry ceiling,
     * as the reconciler's own cancel pass and retireRetryable() do.
     * Stamped CANCEL_SUPERSEDED, so a later reconcile that wants a
     * row's key again revives it. A role change that leaves an
     * account without field access calls it for the account's
     * servicer reminders and incomplete-log nudges
     * (ServiceVisitService::reconcileRemindersFor()), where a
     * per-visit reconcile would cost queries per row. Read through
     * idx_recipient.
     *
     * @param string[] $slugs
     * @return int Rows affected
     */
    public function retireForRecipient(string $recipientClass, int $recipientId, string $subjectClass, array $slugs): int
    {
        $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs))));

        if ($recipientClass === '' || $recipientId <= 0 || $subjectClass === '' || $slugs === []) {
            return 0;
        }

        $affected = $this->executeUpdate(
            $this->query()
                ->filter('recipient_model', $recipientClass)
                ->filter('recipient_id', $recipientId)
                ->filter('subject_model', $subjectClass)
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
                ->wherePrepared(
                    'message_slug IN (' . implode(', ', array_fill(0, count($slugs), '%s')) . ')',
                    ...$slugs
                )
                ->where("(status = 'pending' OR (status = 'failed' AND attempts < max_attempts))"),
            [
                'status'        => 'cancelled',
                'error_message' => MessageQueue::CANCEL_SUPERSEDED,
            ]
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * Retire the reconciler's rows of every subject a parent holds,
     * in one UPDATE: pending rows, and failed rows still under their
     * retry ceiling, stamped CANCEL_SUPERSEDED, as retireForRecipient()
     * does. The subjects are read by their parent column in their own
     * table ($subjectTable, bound as %i like the column), so a service
     * with a year of visits costs one statement however many it holds.
     * Trashing a service calls it for its visits
     * (ServiceVisitService::holdForTrash()): their reminders wait in
     * the trash with them, and the restore's reconcile revives those
     * still ahead.
     *
     * @return int Rows affected
     */
    public function retireForParent(string $subjectClass, string $subjectTable, string $parentColumn, int $parentId): int
    {
        if ($subjectClass === '' || $subjectTable === '' || $parentColumn === '' || $parentId <= 0) {
            return 0;
        }

        $affected = $this->executeUpdate(
            $this->query()
                ->filter('subject_model', $subjectClass)
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
                ->where("(status = 'pending' OR (status = 'failed' AND attempts < max_attempts))")
                ->wherePrepared(
                    'subject_id IN (SELECT s.id FROM %i AS s WHERE s.%i = %d)',
                    $subjectTable,
                    $parentColumn,
                    $parentId
                ),
            [
                'status'        => 'cancelled',
                'error_message' => MessageQueue::CANCEL_SUPERSEDED,
            ]
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * Stamp CANCEL_SUPERSEDED on every cancelled reconciler row of one
     * subject that is due today or later, whoever cancelled it, so the
     * subject's next reconcile revives the ones it still wants and
     * leaves the rest cancelled. One UPDATE. Restoring a skipped visit
     * calls it inside its booking (ServiceVisitService::restore()):
     * the visit is on again, so a reminder cancelled by hand in the
     * Queue tab, or by a skip made before 1.1.0 (whose cancel carries
     * no stamp), comes back with the rest. A row whose day has passed
     * keeps its own reason.
     *
     * @return int Rows affected
     */
    public function restampCancelled(string $class, int $id, string $today): int
    {
        if ($class === '' || $id <= 0) {
            return 0;
        }

        $affected = $this->executeUpdate(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'cancelled')
                ->filter('managed_by', MessageQueue::MANAGED_BY_RECONCILER)
                ->wherePrepared('scheduled_for >= %s', $today . ' 00:00:00'),
            ['error_message' => MessageQueue::CANCEL_SUPERSEDED]
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * Cancel a subject's failed rows still under their retry
     * ceiling, which the worker would otherwise pick up again: the
     * delete cascade's second half, beside cancelForSubject(). A row
     * past its ceiling stays failed, as retireRetryable() leaves it.
     *
     * @return int Rows affected
     */
    public function cancelRetryableForSubject(string $class, int $id, string $reason): int
    {
        $affected = $this->executeUpdate(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'failed')
                ->where('attempts < max_attempts'),
            [
                'status'        => 'cancelled',
                'error_message' => $reason,
            ]
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * Put back in line the rows the delete cascade cancelled for a
     * subject that is being restored, where nothing else would:
     * rows written directly (managed_by NULL: testimonial and survey
     * requests, campaign sends, import welcomes), which the
     * reconciler never declares and so never revives. Its own rows
     * come back through ScheduleReconciler::reconcile().
     *
     * Only rows carrying the cascade's CANCEL_SUPERSEDED stamp,
     * which nothing but the cascade writes on an unmanaged row, so
     * a cancel made by hand or a worker refusal holds; and only
     * those still due today or later, so a restore never sends what
     * was meant for a day long past. Returns the count revived.
     */
    public function reviveCascadeCancelled(string $class, int $id, string $today): int
    {
        $affected = $this->executeUpdate(
            $this->query()
                ->filter('subject_model', $class)
                ->filter('subject_id', $id)
                ->filter('status', 'cancelled')
                ->filter('error_message', MessageQueue::CANCEL_SUPERSEDED)
                ->where('managed_by IS NULL')
                ->wherePrepared('scheduled_for >= %s', $today . ' 00:00:00'),
            [
                'status'        => 'pending',
                'attempts'      => 0,
                'error_message' => null,
                'leased_at'     => null,
            ]
        );

        if ($affected > 0) {
            self::bustMemo();
        }

        return $affected;
    }

    /**
     * Atomically cancel a single row only if it is still
     * pending. Returns true when this call flipped it.
     * Mirrors lease() so a row the worker has already leased
     * (processing) or finished (sent/failed) is never
     * retroactively cancelled. Reached through
     * MessageQueue::cancelIfPending(). Raw SQL required for the
     * atomic status check + flip.
     */
    public function cancelIfPending(int $id): bool
    {
        $affected = $this->db->query(
            $this->db->prepare(
                "UPDATE %i
                 SET status = 'cancelled'
                 WHERE id = %d
                   AND status = 'pending'",
                $this->table,
                $id
            )
        );

        if ((int) $affected === 1) {
            self::bustMemo();
            return true;
        }

        return false;
    }

    /**
     * Count of sent rows for a (subject, slug). Indexes tier
     * progression for tiered escalation. Request-scoped memo
     * avoids duplicate queries per save.
     */
    public function countSentBySubject(
        string $class,
        int $id,
        string $slug
    ): int {
        $key = $class . '|' . $id . '|' . $slug;
        if (isset(self::$sentCountMemo[$key])) {
            return self::$sentCountMemo[$key];
        }

        $count = (int) $this->db->get_var(
            $this->db->prepare(
                "SELECT COUNT(*) FROM %i
                 WHERE subject_model = %s
                   AND subject_id    = %d
                   AND message_slug  = %s
                   AND status        = 'sent'",
                $this->table,
                $class,
                $id,
                $slug
            )
        );

        return self::$sentCountMemo[$key] = $count;
    }

    /**
     * Outcome tally for every row of one subject's batch.
     *
     * active counts rows that can still send: pending,
     * processing, or failed inside the retry ceiling. sent and
     * failed count terminal outcomes, failed meaning the retry
     * ceiling is spent. Cancelled rows fall out of all three --
     * they neither sent nor will, so a batch that ends on a
     * cancellation still reads as complete.
     *
     * Conditional aggregate in one pass, so raw SQL.
     *
     * @return array{active:int, sent:int, failed:int}
     */
    public function batchTallyBySubject(string $class, int $id): array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT
                     SUM(CASE
                         WHEN status IN ('pending', 'processing') THEN 1
                         WHEN status = 'failed'
                              AND attempts < max_attempts THEN 1
                         ELSE 0
                     END) AS active,
                     SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END)
                         AS sent,
                     SUM(CASE
                         WHEN status = 'failed'
                              AND attempts >= max_attempts THEN 1
                         ELSE 0
                     END) AS failed
                 FROM %i
                 WHERE subject_model = %s
                   AND subject_id    = %d",
                $this->table,
                $class,
                $id
            ),
            ARRAY_A
        );

        return [
            'active' => (int) ($row['active'] ?? 0),
            'sent'   => (int) ($row['sent']   ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
        ];
    }

    /**
     * Delete terminal rows older than a cutoff date. Prunes
     * completed sends, cancellations, and failures that have
     * exhausted their retry ceiling. Pending, processing, and
     * still-retryable failed rows are never touched. Compound
     * OR condition requires raw SQL.
     *
     * @return int Rows deleted
     */
    public function deleteTerminalOlderThan(string $cutoff): int
    {
        $result = $this->db->query(
            $this->db->prepare(
                "DELETE FROM %i
                 WHERE created_at < %s
                   AND (
                       status IN ('sent', 'cancelled')
                       OR (status = 'failed' AND attempts >= max_attempts)
                   )",
                $this->table,
                $cutoff
            )
        );

        return $result !== false ? (int) $result : 0;
    }

    /**
     * Clear the sent-count memo. Called when a queue row
     * flips to sent or cancelled.
     */
    public static function bustMemo(): void
    {
        self::$sentCountMemo = [];
    }

    // -- View-mode scope (Logs hub Queue tab)

    /**
     * The queue table has no deleted_at or draft columns, so
     * the default draft/trash scoping does not apply. The
     * Queue tab surfaces only pending rows -- the messages
     * still waiting to send. Processing is momentary (and stale
     * leases are reclaimed by ProcessMessageQueue), and
     * terminal rows (sent, failed, cancelled) belong elsewhere:
     * sent rows show in the Messages tab, failures surface there
     * and via tssg_notifier_failed. The status literal is fixed,
     * so the raw fragment is injection-safe.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        $query->where("status = 'pending'");
    }

    // -- Search (Logs hub Queue tab)

    /**
     * Search the queue by rendered subject, template slug, and
     * source module. Sorts soonest-send first by default.
     * includeDeleted skips the deleted_at filter the search
     * layer would otherwise add (no such column here).
     */
    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['rendered_subject', 'message_slug', 'subject_model'],
            dateFields: ['scheduled_for', 'created_at'],
            defaultSortField: 'scheduled_for',
            defaultSortDirection: 'ASC',
            includeDeleted: true,
        );
    }

    /**
     * Run a queue write without letting a constraint violation
     * take the request down.
     *
     * These statements move many rows at once, or one row into a
     * shared state. A single unexpected duplicate should cost that
     * row its turn, not abort the sweep and leave every message
     * behind it stuck. The error is still recorded for the log;
     * only the fatal is suppressed.
     */
    private function quietly(callable $write): mixed
    {
        $previous = $this->db->suppress_errors(true);

        try {
            return $write();
        } finally {
            $this->db->suppress_errors($previous);
        }
    }
}
