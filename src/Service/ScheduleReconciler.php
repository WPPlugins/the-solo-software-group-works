<?php
// src/Service/ScheduleReconciler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Repository\MessageQueueRepository;

/**
 * Converges the message queue to match a subject's desired
 * schedule state. Reads desiredSchedules() from the subject,
 * reads currently-open queue rows for the subject, then:
 *
 *   - cancels open rows that are no longer desired, and retires
 *     failed rows still due a retry the same way
 *   - inserts desired rows that don't yet exist and haven't
 *     already been sent
 *
 * Fired from two places:
 *   1. AbstractModel::save() after any subject save where
 *      the schedule fingerprint changed.
 *   2. ProcessMessageQueue after a successful dispatch, so
 *      tiered escalations (invoice-pastdue) can roll forward
 *      to the next tier once the previous fired.
 *
 * One-shot safety: a desired entry is skipped when a sent row
 * already matches its key. Without this, a fixed-date one-shot
 * (such as service-log-incomplete) would be re-created on every
 * post-dispatch reconcile -- the just-sent row is no longer
 * open, so the open-only check alone never blocks it. Tiered
 * schedules are unaffected: each tier carries a distinct
 * scheduled_for, so a fired tier's sent row never matches the
 * next tier's key.
 *
 * Revival: a desired entry whose key matches a cancelled row the
 * schedule itself retired revives that row (pending, attempts
 * reset) instead of inserting. uq_message omits status, so the
 * cancelled row still holds the key and a fresh insert would
 * collide and be dropped, so skipping a visit and then restoring it
 * would lose the visit's reminders. The cancel pass stamps its rows
 * MessageQueue::CANCEL_SUPERSEDED, as the subject cascade does, and
 * only a stamped row is revived. A cancel made by hand (the Queue
 * tab, the assistant's cancel tool) or by a worker gate carries no
 * stamp, so the cancel holds: the row is still read back, and its
 * key counts as taken, so nothing is inserted beside it (the insert
 * would only collide on uq_message and leave a database error in the
 * log). Rows cancelled before the stamp existed carry none either.
 * The one exception is a skipped visit put back on: its restore
 * first stamps every cancelled row of the visit still ahead
 * (MessageQueueRepository::restampCancelled()), whoever cancelled
 * it, since the visit is on again; this reconcile then revives the
 * ones the visit still wants. The one-shot sent-row rule is
 * unchanged.
 *
 * Failed rows: a row the worker is retrying, or gave up on, still
 * holds its key, so it counts as present and nothing is inserted
 * beside it (the insert would collide). It is not revived just
 * because its key is still wanted: every successful send
 * reconciles its subject again, and a reset would hand a message
 * that keeps failing a fresh set of attempts, and a fresh failure
 * alert, each time a sibling goes out. A failed row still due a
 * retry that the schedule stops wanting (a visit reassigned away)
 * is retired with the CANCEL_SUPERSEDED stamp instead, so the
 * retry loop cannot deliver it, and wanting its key again revives
 * it under the rule below. One past its ceiling is terminal, like
 * a sent row. A row mid-send counts as present too.
 *
 * A row is revived only while its date has not passed: one that
 * fell due while cancelled stays cancelled, and no fresh row takes
 * its key. Revived late, it would go out on the worker's next tick
 * (a testimonial follow-up weeks after the request expired, every
 * missed tier of a restored overdue invoice in turn), and only
 * some models drop past entries from desiredSchedules(). Dates
 * compare as days, as those models' filters do, so a row due
 * earlier today still comes back.
 *
 * Scope: only rows stamped MANAGED_BY_RECONCILER are read back,
 * so the cancel pass can never touch a row another system parked
 * under the same subject. A subject that schedules its own
 * automatic messages can therefore also carry an admin-initiated
 * send without the two colliding.
 *
 * Idempotent. Concurrent invocations converge thanks to the
 * unique index on message_queue (subject_model, subject_id,
 * message_slug, recipient_model, recipient_id, scheduled_for).
 * Status is deliberately outside the key; MessageQueueTable
 * carries the reasoning.
 *
 * Recipient resolution: if a desired entry omits 'recipient',
 * the reconciler calls $subject->defaultRecipient() and uses
 * that. If defaultRecipient also returns null, the entry is
 * skipped (no row to dispatch to).
 */
final class ScheduleReconciler
{
    /** Subjects read back per query by reconcileMany(). */
    private const BATCH = 200;

    public static function reconcile(HasScheduledMessages $subject): void
    {
        $subjectId = (int) ($subject->id ?? 0);
        if ($subjectId === 0) {
            return;
        }

        $subjectClass = get_class($subject);
        $repo         = new MessageQueueRepository();

        self::converge($subject, [
            'open'      => $repo->findOpenBySubject($subjectClass, $subjectId),
            'sent'      => $repo->findSentBySubject($subjectClass, $subjectId),
            'cancelled' => $repo->findCancelledBySubject($subjectClass, $subjectId),
            'held'      => $repo->findHeldBySubject($subjectClass, $subjectId),
        ], $repo);
    }

    /**
     * reconcile() for many subjects at once, reading their queue
     * rows back in one query per BATCH subjects of a class instead
     * of four per subject; the writes are still each subject's own.
     * For a fan-out such as a service's lead change, which converges
     * every upcoming visit's reminders inside the save. The rows
     * read are the four sets reconcile() reads, split the same way
     * (MessageQueueRepository::reconcilerRowsBySubjects()).
     *
     * @param array<int, mixed> $subjects anything not scheduling
     *                                    messages is skipped
     */
    public static function reconcileMany(array $subjects): void
    {
        $groups = [];
        foreach ($subjects as $subject) {
            if ($subject instanceof HasScheduledMessages && (int) ($subject->id ?? 0) > 0) {
                $groups[get_class($subject)][(int) $subject->id] = $subject;
            }
        }

        $repo = new MessageQueueRepository();

        foreach ($groups as $class => $group) {
            foreach (array_chunk($group, self::BATCH, true) as $chunk) {
                $rows = $repo->reconcilerRowsBySubjects($class, array_keys($chunk));

                foreach ($chunk as $id => $subject) {
                    self::converge($subject, $rows[$id] ?? [], $repo);
                }
            }
        }
    }

    /**
     * Converge one subject's queue on what it desires, given its
     * reconciler-owned rows: 'open' (pending), 'sent', 'cancelled'
     * (any reason; only a CANCEL_SUPERSEDED one is revived) and
     * 'held' (processing or failed).
     *
     * @param array<string, MessageQueue[]> $rows
     */
    private static function converge(HasScheduledMessages $subject, array $rows, MessageQueueRepository $repo): void
    {
        $desired      = $subject->desiredSchedules();
        $desiredByKey = [];
        foreach ($desired as $entry) {
            $resolved = self::resolveEntry($entry, $subject);
            if ($resolved === null) {
                continue;
            }
            $desiredByKey[self::key($resolved)] = $resolved;
        }

        $open = $rows['open'] ?? [];
        $openByKey = [];
        foreach ($open as $row) {
            $openByKey[self::rowKey($row)] = $row;
        }

        $sent = $rows['sent'] ?? [];
        $sentByKey = [];
        foreach ($sent as $row) {
            $sentByKey[self::rowKey($row)] = true;
        }

        // uq_message makes a repeated key impossible; should one
        // appear anyway, the first row is the one revived.
        $cancelled = $rows['cancelled'] ?? [];
        $cancelledByKey = [];
        foreach ($cancelled as $row) {
            $cancelledByKey[self::rowKey($row)] ??= $row;
        }

        // Rows the worker still holds: mid-send, or failed.
        $held = $rows['held'] ?? [];
        $heldByKey = [];
        foreach ($held as $row) {
            $heldByKey[self::rowKey($row)] ??= $row;
        }

        // Cancel rows in open but not desired, stamped so a later
        // reconcile that wants them again can revive them. A failed
        // row still due a retry is retired the same way.
        foreach ($openByKey as $key => $row) {
            if (!isset($desiredByKey[$key])) {
                $row->cancel(MessageQueue::CANCEL_SUPERSEDED);
            }
        }
        foreach ($heldByKey as $key => $row) {
            if (!isset($desiredByKey[$key]) && $row->canRetry()) {
                $repo->retireRetryable((int) $row->id);
            }
        }

        // Insert rows in desired but neither open, held nor already
        // sent. A cancelled row holding the key is revived instead
        // when the schedule retired it and its day has not passed;
        // any other cancel (by hand, a gate refusal) holds, and no
        // insert is tried beside it.
        $today = current_time('Y-m-d');

        foreach ($desiredByKey as $key => $entry) {
            if (isset($openByKey[$key]) || isset($heldByKey[$key]) || isset($sentByKey[$key])) {
                continue;
            }
            if (isset($cancelledByKey[$key])) {
                $row = $cancelledByKey[$key];

                if ((string) $row->error_message === MessageQueue::CANCEL_SUPERSEDED
                    && substr((string) $entry['scheduled_for'], 0, 10) >= $today
                ) {
                    self::revive($row, $entry, $repo);
                }
                continue;
            }
            self::insert($entry, $subject);
        }
    }

    /**
     * Fill in recipient via defaultRecipient when omitted.
     * Returns null when no recipient can be resolved.
     */
    private static function resolveEntry(
        array $entry,
        HasScheduledMessages $subject
    ): ?array {
        if (empty($entry['slug']) || empty($entry['scheduled_for'])) {
            return null;
        }

        if (!isset($entry['recipient'])) {
            $fallback = $subject->defaultRecipient();
            if ($fallback === null) {
                return null;
            }
            $entry['recipient'] = $fallback;
        }

        return $entry;
    }

    private static function insert(
        array $entry,
        HasScheduledMessages $subject
    ): void {
        MessageQueue::schedule(
            slug:         $entry['slug'],
            subject:      $subject,
            scheduledFor: $entry['scheduled_for'],
            recipient:    $entry['recipient'],
            context:      $entry['context'] ?? [],
            gate:         $entry['gate']    ?? null,
            managedBy:    MessageQueue::MANAGED_BY_RECONCILER
        );
    }

    /**
     * Bring a cancelled row back for a desired entry. Context and
     * gate are rebuilt the way MessageQueue::schedule() writes
     * them, so the revived row carries the entry as it is now.
     */
    private static function revive(
        MessageQueue $row,
        array $entry,
        MessageQueueRepository $repo
    ): void {
        $gate = $entry['gate'] ?? null;
        $hasGate = is_array($gate) && count($gate) === 2;

        $repo->revive((int) $row->id, [
            'context_json' => !empty($entry['context']) ? wp_json_encode($entry['context']) : null,
            'gate_class'   => $hasGate ? (string) $gate[0] : null,
            'gate_method'  => $hasGate ? (string) $gate[1] : null,
        ]);
    }

    /**
     * Identity key for a desired entry. Includes recipient
     * so multi-recipient cases (admin + client reminders at
     * the same time) don't collapse onto each other.
     */
    private static function key(array $entry): string
    {
        $recipient = $entry['recipient'];
        $rClass    = get_class($recipient);
        $rId       = MessageQueue::recipientId($recipient);

        return $entry['slug']
             . '|' . $entry['scheduled_for']
             . '|' . $rClass
             . '|' . $rId;
    }

    /**
     * Identity key for an existing queue row. Mirrors key().
     */
    private static function rowKey(MessageQueue $row): string
    {
        return ((string) $row->message_slug)
             . '|' . ((string) $row->scheduled_for)
             . '|' . ((string) $row->recipient_model)
             . '|' . ((int)    $row->recipient_id);
    }
}
