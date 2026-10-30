<?php
// src/Service/DeclaresCalendarEntries.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Default helpers for HasCalendarEntries implementers. Mixed
 * into every calendar subject so the AbstractModel save hook can
 * short-circuit reconciliation when calendarEntries() output
 * didn't change.
 *
 * Two fingerprints, as SchedulesMessages has:
 *   calendarFingerprint()       computed against current state
 *   calendarFingerprintBefore() computed against $original
 *                               (the loaded, pre-mutation state)
 *
 * The before fingerprint temporarily swaps $attributes with
 * $original so calendarEntries() reads the as-persisted state.
 * PHP is single-threaded so the swap is safe within a save call.
 *
 * calendarWindow() is where a visit's, a task's and a project's
 * days are worked out. A meeting's row reads
 * Meeting::proposedDateTime() and endDateTime() instead, the pair
 * its .ics is built from, so the row and the download agree.
 */
trait DeclaresCalendarEntries
{
    /**
     * Stable hash of the current declaration. Entries are plain
     * scalars, so the JSON encoding is the same across requests.
     */
    public function calendarFingerprint(): string
    {
        return md5((string) wp_json_encode($this->calendarEntries()));
    }

    /**
     * Fingerprint computed against the model's loaded state (the
     * $original snapshot from when it was hydrated). Returns empty
     * string when the model hasn't been loaded yet (new record),
     * which signals the save hook to always reconcile.
     */
    public function calendarFingerprintBefore(): string
    {
        if (empty($this->original)) {
            return '';
        }

        $current = $this->attributes;
        $this->attributes = $this->original;
        try {
            return $this->calendarFingerprint();
        } finally {
            $this->attributes = $current;
        }
    }

    /**
     * Start, end and all-day flag for one day of an entry.
     *
     * No time means all day: midnight to the next midnight. A time
     * runs for $hours, or IcsService::DEFAULT_HOURS when none is
     * given, rounded to the minute. The arithmetic is wall-clock
     * (the dates are site-local and carry no zone), so it runs in
     * UTC, where a DST change can never stretch or shorten a day.
     *
     * Null when the date or the time does not parse; the caller
     * declares nothing for that day.
     *
     * @return array{starts_at: string, ends_at: string, all_day: int}|null
     */
    protected function calendarWindow(string $date, ?string $time, ?float $hours): ?array
    {
        $utc  = new DateTimeZone('UTC');
        $date = trim($date);
        $day  = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $utc);

        if ($day === false || $day->format('Y-m-d') !== $date) {
            return null;
        }

        $time = trim((string) $time);

        if ($time === '') {
            return [
                'starts_at' => $day->format('Y-m-d H:i:s'),
                'ends_at'   => $day->modify('+1 day')->format('Y-m-d H:i:s'),
                'all_day'   => 1,
            ];
        }

        // TIME columns read back as H:i:s; a hand-entered H:i is
        // accepted too.
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date . ' ' . $time, $utc);

        if ($start === false || $start->format('H:i:s') !== $time) {
            return null;
        }

        $minutes = (int) round(($hours > 0 ? $hours : IcsService::DEFAULT_HOURS) * 60);

        return [
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at'   => $start->modify('+' . $minutes . ' minutes')->format('Y-m-d H:i:s'),
            'all_day'   => 0,
        ];
    }
}
