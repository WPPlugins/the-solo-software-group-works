<?php
// src/Contracts/DescribesCalendarEntry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * A calendar subject an app declares (a Books bill's due date) that
 * labels its own rows: the title a window shows, the client it
 * concerns when the row carries none, the link this viewer may
 * follow and the facts its detail sheet lists. CalendarEntry reads
 * it while labelling a window, and CalendarService::detail() hands
 * the detail array to the kind's own partial under 'subject'. The
 * CRM's four kinds are labelled by core itself; a subject
 * implementing this is every other kind.
 */
interface DescribesCalendarEntry
{
    /**
     * @return array{title: string, client?: string, url: string, detail?: array<string, mixed>}
     */
    public function calendarDisplay(int $viewer, string $today): array;
}
