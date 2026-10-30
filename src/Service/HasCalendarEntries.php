<?php
// src/Service/HasCalendarEntries.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

/**
 * Subjects that appear on the calendar declare this interface
 * and return the rows they should hold from calendarEntries().
 * CalendarReconciler converges the calendar table to match the
 * declaration; nothing else writes a calendar row.
 *
 * Pure function contract: calendarEntries() must be a
 * deterministic function of model state (plus the parent row it
 * reads, such as a visit's service), no randomness or side
 * effects. Two calls on the same state return identical output,
 * which is what lets the save hook skip a reconcile when the
 * fingerprint did not move.
 *
 * Implementing classes typically mix in the DeclaresCalendarEntries
 * trait for the fingerprint helpers and the shared day window.
 *
 * A subject may also define a static primeCalendarBatch(array
 * $subjects): void. CalendarReconciler::reconcileMany() calls it
 * once per class before reconciling the group, so a batch of
 * visits loads its services in one query instead of one each.
 */
interface HasCalendarEntries
{
    /**
     * Declare what calendar rows should currently exist for this
     * subject. Return an empty array for "nothing on the calendar
     * right now" (a draft, a trashed record, no date, a terminal
     * status that shows nowhere).
     *
     * One entry per day: a ten-day visit returns ten entries keyed
     * 'main', 'd2' ... 'd10' (CalendarEntry::entryKey()). Every key
     * is present on every entry:
     *   entry_key     string   CalendarEntry::entryKey($day).
     *   kind          string   CalendarEntry::KIND_*.
     *   status        ?string  The subject's own status word.
     *   user_id       ?int     The assignee.
     *   lead_user_id  ?int     The lead the row is also shown to.
     *   client_id     ?int
     *   job_id        ?int
     *   starts_at     string   Site-local Y-m-d H:i:s.
     *   ends_at       string   Site-local Y-m-d H:i:s.
     *   all_day       int      0 or 1.
     *   blocks_time   int      0 or 1; whether it counts as busy.
     *   span_day      int      This row's day of the span, from 1.
     *   span_days     int      Days in the span, from 1.
     *   uid           string   CalendarEntry::uid($kind, $id, $day).
     *
     * The reconciler casts the types, stores ids of zero or less
     * and an empty status as NULL, and skips (with a debug line)
     * an entry missing its kind, its uid, or a well-formed
     * starts_at or ends_at.
     *
     * @return array<int, array{
     *     entry_key: string,
     *     kind: string,
     *     status: ?string,
     *     user_id: ?int,
     *     lead_user_id: ?int,
     *     client_id: ?int,
     *     job_id: ?int,
     *     starts_at: string,
     *     ends_at: string,
     *     all_day: int,
     *     blocks_time: int,
     *     span_day: int,
     *     span_days: int,
     *     uid: string,
     * }>
     */
    public function calendarEntries(): array;
}
