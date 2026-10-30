<?php
// src/Service/IcsEvent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use DateTimeImmutable;

/**
 * One calendar entry, described in the terms iCalendar needs and
 * nothing more.
 *
 * IcsService formats these. Whether the entry came from a meeting
 * or a service visit is the caller's business, which is what lets
 * the same formatter serve both without either model leaking into
 * RFC 5545 concerns.
 *
 * allDay is not the same as "no time set". An entry with no time
 * has to be published as a date-valued VEVENT, otherwise every
 * calendar client shows it at midnight. end is optional: a timed
 * entry without one gets an hour, an all-day one gets a day.
 *
 * uid is the identity a calendar client updates against, so a
 * moved appointment must keep the uid of the one it replaced.
 * Reuse it deliberately; a fresh uid produces a duplicate entry
 * rather than a change.
 *
 * sequence is the calendar row's, and only rises: a client keeps
 * the copy with the higher number, so a change has to carry one.
 * lastModified is the row's updated_at, and in a feed or an export
 * it is also the event's DTSTAMP, so the same data renders the same
 * bytes however often it is fetched (an invitation stamps the time
 * it was made; IcsService::eventLines()). Both stay at their
 * defaults for an event with no row behind it yet.
 *
 * transparent marks an event that blocks no time (a skipped visit,
 * a meeting not yet accepted). dailyCount above 1 repeats the same
 * window on consecutive days, for a timed visit that spans several.
 */
final class IcsEvent
{
    public const STATUS_CONFIRMED = 'CONFIRMED';
    public const STATUS_TENTATIVE = 'TENTATIVE';
    public const STATUS_CANCELLED = 'CANCELLED';

    public function __construct(
        public string $uid,
        public DateTimeImmutable $start,
        public string $summary,
        public ?DateTimeImmutable $end = null,
        public bool $allDay = false,
        public string $description = '',
        public string $location = '',
        public int $sequence = 0,
        public ?DateTimeImmutable $lastModified = null,
        public string $status = self::STATUS_CONFIRMED,
        public bool $transparent = false,
        public int $dailyCount = 1,
    ) {
    }
}
