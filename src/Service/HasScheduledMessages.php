<?php
// src/Service/HasScheduledMessages.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

/**
 * Subjects that schedule queued notifications declare this
 * interface and return their desired schedule state from
 * desiredSchedules(). ScheduleReconciler converges the queue
 * to match the declaration.
 *
 * Pure function contract: desiredSchedules() must be a
 * deterministic function of model state, no randomness or
 * side effects. Two calls on the same model state return
 * identical output.
 *
 * Implementing classes typically mix in the SchedulesMessages
 * trait for the default fingerprint helpers.
 */
interface HasScheduledMessages
{
    /**
     * Declare what queue rows should currently exist for this
     * subject. The reconciler converges the queue to match.
     * Return an empty array for "nothing should be scheduled
     * right now" (e.g. cancelled / terminal status).
     *
     * Each entry shape:
     *   slug          string       Notifier template slug.
     *   scheduled_for string       MySQL datetime (Y-m-d H:i:s).
     *   context       array        Merge-tag + gate context.
     *   recipient     ?object      Omit for lazy resolution.
     *   gate          ?array       [class, method] static, bool.
     *
     * @return array<int, array{
     *     slug: string,
     *     scheduled_for: string,
     *     context?: array,
     *     recipient?: object,
     *     gate?: array{0: class-string, 1: string},
     * }>
     */
    public function desiredSchedules(): array;

    /**
     * Returned when a queue row has recipient_model = NULL
     * (lazy scheduling). The worker calls this at dispatch
     * time. Return null if the subject has no natural default.
     */
    public function defaultRecipient(): ?object;
}
