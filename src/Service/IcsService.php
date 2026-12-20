<?php
// src/Service/IcsService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;

/**
 * Generates standard iCalendar (.ics) content per RFC 5545.
 *
 * One builder serves one event or many. calendar() knows only about
 * IcsEvent, so the formatting rules live in one place whatever is
 * being published: lines folded at 75 octets without splitting a
 * UTF-8 sequence, CRLF endings, and per event the row's SEQUENCE and
 * LAST-MODIFIED. METHOD appears only on a single invitation
 * (render()); a subscribed feed and an exported file carry none.
 *
 * DTSTAMP follows METHOD. In a published calendar it is the event's
 * lastModified, never the time of the request, so the same data
 * renders the same bytes and a feed's ETag holds until something in
 * it changes. An invitation stamps the time it was made, as RFC 5545
 * asks of an object with a METHOD: the row's SEQUENCE does not move
 * for a new meeting location or jobsite address, and the later
 * DTSTAMP is what lets a file added again after such an edit count
 * as the newer copy.
 *
 * Two mappings turn a record into an event. forVisit() (with
 * forMeeting() for the meeting page) is the client-facing one,
 * behind the Add to calendar links: a visit is named for the
 * business and placed at its jobsite, never given the internal
 * service title. CalendarEntry::toIcsEvent() is the staff mapping,
 * for the personal feed and the .ics export. Both give a visit the
 * same uid, the root of its reschedule chain, so moving a visit
 * updates the entry already in someone's calendar instead of
 * leaving them with two.
 */
final class IcsService
{
    /**
     * Fallback length for a timed entry that names no duration.
     * Public because the calendar rows share it: a visit's row and
     * its .ics end at the same minute.
     */
    public const DEFAULT_HOURS = 1.0;

    /** The frozen host of every calendar UID (domain()). */
    public const UID_HOST_OPTION = 'tssg_works_calendar_uid_host';

    /** METHOD of a single invitation, the one place a METHOD belongs. */
    public const METHOD_REQUEST = 'REQUEST';

    /** RFC 5545's line limit, CRLF excluded. */
    private const LINE_OCTETS = 75;

    /**
     * Calendar content for a meeting, or '' when it has no
     * proposed time to publish.
     *
     * Reads the meeting's chosen slot (the client's counter while
     * it is rescheduled), the same pair its calendar row holds. A
     * meeting with no time is an all-day entry ending at the next
     * midnight, not a timed one at 00:00.
     *
     * $entry is the meeting's calendar row, for its uid, SEQUENCE
     * and LAST-MODIFIED. Without one the uid is the one the row
     * would carry, so a file saved before the row existed is still
     * the same event.
     */
    public static function forMeeting(Meeting $meeting, ?CalendarEntry $entry = null): string
    {
        $start = $meeting->proposedDateTime();
        $end   = $meeting->endDateTime();

        if (!$start || !$end) {
            return '';
        }

        $title = trim((string) ($meeting->title ?? ''));
        if ($title === '') {
            $company = Settings::companyName();
            $title   = $company !== ''
                ? 'Meeting with ' . $company
                : 'Meeting';
        }

        $uid = $entry !== null && (string) $entry->uid !== ''
            ? (string) $entry->uid
            : CalendarEntry::uid(CalendarEntry::KIND_MEETING, (int) $meeting->id);

        return self::render(new IcsEvent(
            uid:          $uid,
            start:        $start,
            summary:      $title,
            end:          $end,
            allDay:       $meeting->isUntimed(),
            description:  (string) ($meeting->description ?? ''),
            location:     (string) ($meeting->location ?? ''),
            sequence:     $entry !== null ? (int) $entry->sequence : 0,
            lastModified: self::entryModified($entry),
        ));
    }

    /**
     * Calendar content for a service visit, or '' when it has no
     * date to publish.
     *
     * A visit with no time of its own and no service default is
     * published as an all-day entry: the client knows which day the
     * work happens, not which hour, and a midnight timestamp would
     * claim otherwise. A span of several days is one event either
     * way: all-day through the morning after its last day, or the
     * first day's window repeated daily, at the same wall-clock
     * time across a daylight-saving change (repeatZone()).
     *
     * $entry is the visit's main calendar row. It lends its uid,
     * SEQUENCE and LAST-MODIFIED and nothing else; what the client
     * sees is still worked out here.
     *
     * @param Service|null $service Parent service when the caller
     *                              already holds it
     */
    public static function forVisit(
        ServiceVisit $visit,
        ?Service $service = null,
        ?CalendarEntry $entry = null
    ): string {
        if (empty($visit->scheduled_date)) {
            return '';
        }

        $service ??= $visit->service();
        $time      = $visit->effectiveTime($service);
        $tz        = wp_timezone();
        $days      = $visit->spanDays();

        // Named for the business, never the service record. This
        // entry sits in the client's calendar indefinitely, and the
        // service title is an internal label they were never shown.
        $company = Settings::companyName();
        $summary = $company !== ''
            ? 'Service visit - ' . $company
            : 'Service visit';

        $jobsite  = $visit->effectiveJobsite($service);
        $location = $jobsite ? $jobsite->singleLine() : '';

        $uid = $entry !== null && (string) $entry->uid !== ''
            ? (string) $entry->uid
            : self::visitUid($visit);

        $sequence     = $entry !== null ? (int) $entry->sequence : 0;
        $lastModified = self::entryModified($entry);

        if (!$time) {
            $start = self::dateAt((string) $visit->scheduled_date, '00:00:00', $tz);
            if ($start === null) {
                return '';
            }

            // DTEND of a date-valued event is exclusive, so a span
            // ends on the morning after its last day.
            $last = $days > 1
                ? self::dateAt($visit->lastDate(), '00:00:00', $tz)
                : null;

            return self::render(new IcsEvent(
                uid:          $uid,
                start:        $start,
                summary:      $summary,
                end:          ($last ?? $start)->modify('+1 day'),
                allDay:       true,
                location:     $location,
                sequence:     $sequence,
                lastModified: $lastModified,
            ));
        }

        $start = self::dateAt((string) $visit->scheduled_date, $time, $tz);
        if ($start === null) {
            return '';
        }

        $hours = $visit->effectiveDuration($service) ?: self::DEFAULT_HOURS;

        return self::render(new IcsEvent(
            uid:          $uid,
            start:        $start,
            summary:      $summary,
            end:          $start->modify('+' . (int) round($hours * 60) . ' minutes'),
            location:     $location,
            sequence:     $sequence,
            lastModified: $lastModified,
            dailyCount:   $days,
        ));
    }

    /**
     * Serialise an event as a single invitation: one VEVENT, with
     * METHOD:REQUEST and an ORGANIZER.
     *
     * METHOD:REQUEST with a stable uid is what makes a calendar
     * client treat a re-sent entry as an update to the one it
     * already holds; the rising SEQUENCE tells it which copy is the
     * newer, and at an equal SEQUENCE the later DTSTAMP does.
     */
    public static function render(IcsEvent $event): string
    {
        return self::calendar([$event], self::METHOD_REQUEST);
    }

    /**
     * One VCALENDAR holding every event given, in the order given.
     *
     * With no $method this is a published calendar: a feed or an
     * export, no ORGANIZER, nothing that asks the reader to reply.
     * $name and $refreshInterval are a feed's: what the subscribing
     * app calls the calendar, and how often it should check back
     * (an ISO 8601 duration such as PT1H).
     *
     * @param IcsEvent[] $events Anything else in the list is skipped
     */
    public static function calendar(
        array $events,
        ?string $method = null,
        string $name = '',
        string $refreshInterval = ''
    ): string {
        $events = array_values(array_filter(
            $events,
            static fn($event): bool => $event instanceof IcsEvent
        ));

        $lines = self::headerLines($method, $name, $refreshInterval);
        array_push($lines, ...self::zoneLines($events));

        foreach ($events as $event) {
            array_push($lines, ...self::eventLines($event, $method !== null));
        }

        return self::serialize(array_merge($lines, self::footerLines()));
    }

    /**
     * The opening lines of a VCALENDAR, unfolded. Public, with
     * eventLines() and footerLines(), so a writer that streams a
     * long calendar can send it a piece at a time.
     *
     * @return list<string>
     */
    public static function headerLines(
        ?string $method = null,
        string $name = '',
        string $refreshInterval = ''
    ): array {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//' . Edition::name() . '//Calendar//EN',
            'CALSCALE:GREGORIAN',
        ];

        if ($method !== null) {
            $lines[] = 'METHOD:' . $method;
        }

        if ($name !== '') {
            $lines[] = 'X-WR-CALNAME:' . self::escape($name);
        }

        // Only a well-formed duration. REFRESH-INTERVAL is the RFC
        // 7986 name, X-PUBLISHED-TTL the one Outlook reads.
        if (preg_match('/^P[0-9WDTHMS]+$/', $refreshInterval)) {
            $lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:' . $refreshInterval;
            $lines[] = 'X-PUBLISHED-TTL:' . $refreshInterval;
        }

        return $lines;
    }

    /**
     * One VEVENT, unfolded.
     *
     * $invitation marks a single invitation (render()). Without it,
     * DTSTAMP is the event's lastModified, so an unchanged event
     * renders the same bytes on every request, and only an event
     * with no row behind it takes the current time. With it, DTSTAMP
     * is the current time (RFC 5545 3.8.7.2, an object with a
     * METHOD), so a download that repeats the copy a client holds,
     * SEQUENCE and all, still ranks as the newer one. It also adds
     * the ORGANIZER, which belongs to an invitation and to nothing a
     * person merely subscribes to.
     *
     * Times are UTC, except a timed event repeated across a change
     * of offset (repeatZone()), which is written in its own zone and
     * needs the VTIMEZONE calendar() adds. Calendar rows are single
     * days, so a writer streaming rows never meets one.
     *
     * @return list<string>
     */
    public static function eventLines(IcsEvent $event, bool $invitation = false): array
    {
        $stamp = $invitation || $event->lastModified === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : $event->lastModified;

        $lines = [
            'BEGIN:VEVENT',
            'UID:' . $event->uid,
            'DTSTAMP:' . self::formatUtc($stamp),
        ];

        if ($event->lastModified !== null) {
            $lines[] = 'LAST-MODIFIED:' . self::formatUtc($event->lastModified);
        }

        $lines[] = 'SEQUENCE:' . max(0, $event->sequence);

        $zone = self::repeatZone($event);

        if ($event->allDay) {
            $end = $event->end ?? $event->start->modify('+1 day');

            $lines[] = 'DTSTART;VALUE=DATE:' . $event->start->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $end->format('Ymd');
        } elseif ($zone !== null) {
            $end  = $event->end ?? $event->start->modify('+1 hour');
            $tzid = $zone->getName();

            $lines[] = 'DTSTART;TZID=' . $tzid . ':' . $event->start->format('Ymd\THis');
            $lines[] = 'DTEND;TZID=' . $tzid . ':' . $end->setTimezone($zone)->format('Ymd\THis');
        } else {
            $end = $event->end ?? $event->start->modify('+1 hour');

            $lines[] = 'DTSTART:' . self::formatUtc($event->start);
            $lines[] = 'DTEND:' . self::formatUtc($end);
        }

        if ($event->dailyCount > 1) {
            $lines[] = 'RRULE:FREQ=DAILY;COUNT=' . $event->dailyCount;
        }

        $lines[] = 'SUMMARY:' . self::escape($event->summary);

        if ($event->description !== '') {
            $lines[] = 'DESCRIPTION:' . self::escape($event->description);
        }

        if ($event->location !== '') {
            $lines[] = 'LOCATION:' . self::escape($event->location);
        }

        if ($invitation) {
            $organizer = Settings::companyName() ?: Edition::name();
            $lines[] = 'ORGANIZER;CN=' . self::escape($organizer)
                . ':MAILTO:' . self::organizerEmail();
        }

        $statuses = [
            IcsEvent::STATUS_CONFIRMED,
            IcsEvent::STATUS_TENTATIVE,
            IcsEvent::STATUS_CANCELLED,
        ];

        $lines[] = 'STATUS:' . (in_array($event->status, $statuses, true)
            ? $event->status
            : IcsEvent::STATUS_CONFIRMED);

        if ($event->transparent) {
            $lines[] = 'TRANSP:TRANSPARENT';
        }

        $lines[] = 'END:VEVENT';

        return $lines;
    }

    /** @return list<string> */
    public static function footerLines(): array
    {
        return ['END:VCALENDAR'];
    }

    /**
     * Lines as file content: each folded, each ended with CRLF.
     *
     * @param string[] $lines
     */
    public static function serialize(array $lines): string
    {
        $out = '';

        foreach ($lines as $line) {
            $out .= self::fold((string) $line) . "\r\n";
        }

        return $out;
    }

    /**
     * Fold to 75 octets per line with a leading-space
     * continuation, backing off cut points that would split a
     * multi-byte UTF-8 sequence.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= self::LINE_OCTETS) {
            return $line;
        }

        $out   = '';
        $first = true;

        while (strlen($line) > 0) {
            $max = $first ? self::LINE_OCTETS : self::LINE_OCTETS - 1;

            if (strlen($line) <= $max) {
                $out .= ($first ? '' : "\r\n ") . $line;
                break;
            }

            $cut = $max;
            while ($cut > 1 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }

            $out  .= ($first ? '' : "\r\n ") . substr($line, 0, $cut);
            $line  = substr($line, $cut);
            $first = false;
        }

        return $out;
    }

    /**
     * A filename a calendar app will accept, derived from what the
     * entry is for.
     */
    public static function filename(string $label): string
    {
        return sanitize_file_name(($label ?: 'event') . '.ics');
    }

    /**
     * Identity for a visit's calendar entry, anchored to the first
     * visit in its reschedule chain so a move updates the client's
     * existing entry rather than adding a second one.
     */
    private static function visitUid(ServiceVisit $visit): string
    {
        return 'visit-' . $visit->calendarRootId() . '@' . self::domain();
    }

    /**
     * The zone a timed event repeated over several days has to be
     * written in, or null when UTC serves. RRULE repeats in the
     * time zone of DTSTART, so a span that runs through a
     * daylight-saving change, repeated in UTC, would put every day
     * after the change an hour off the window its calendar rows
     * keep. Only a span whose UTC offset differs between its first
     * and last day is written in its zone; everything else is UTC.
     */
    private static function repeatZone(IcsEvent $event): ?DateTimeZone
    {
        if ($event->allDay || $event->dailyCount < 2) {
            return null;
        }

        $last = $event->start->modify('+' . ($event->dailyCount - 1) . ' days');

        return $last->getOffset() !== $event->start->getOffset()
            ? $event->start->getTimezone()
            : null;
    }

    /**
     * One VTIMEZONE per zone the events are written in
     * (repeatZone()), covering every day of every such event.
     *
     * @param IcsEvent[] $events
     * @return list<string>
     */
    private static function zoneLines(array $events): array
    {
        $spans = [];

        foreach ($events as $event) {
            $zone = self::repeatZone($event);

            if ($zone === null) {
                continue;
            }

            $name = $zone->getName();
            $last = $event->start->modify('+' . $event->dailyCount . ' days');

            $spans[$name] = [
                'zone' => $zone,
                'from' => min($spans[$name]['from'] ?? $event->start, $event->start),
                'to'   => max($spans[$name]['to'] ?? $last, $last),
            ];
        }

        $lines = [];

        foreach ($spans as $span) {
            array_push($lines, ...self::timezoneLines($span['zone'], $span['from'], $span['to']));
        }

        return $lines;
    }

    /**
     * A zone's offset changes from a year before $from through $to,
     * as a VTIMEZONE: the year back takes in the change that set the
     * offset in force on the first day. Each observance starts at
     * the local time the change happens, read in the offset it
     * leaves.
     *
     * @return list<string>
     */
    private static function timezoneLines(
        DateTimeZone $zone,
        DateTimeImmutable $from,
        DateTimeImmutable $to
    ): array {
        $transitions = $zone->getTransitions(
            $from->modify('-1 year')->getTimestamp(),
            $to->getTimestamp()
        ) ?: [];

        $lines = ['BEGIN:VTIMEZONE', 'TZID:' . $zone->getName()];

        // The first entry is the state the lookup starts in, not a
        // change, so it is only the offset the next one leaves.
        $count = count($transitions);

        for ($i = 1; $i < $count; $i++) {
            $before = (int) $transitions[$i - 1]['offset'];
            $change = $transitions[$i];
            $kind   = $change['isdst'] ? 'DAYLIGHT' : 'STANDARD';

            array_push(
                $lines,
                'BEGIN:' . $kind,
                'DTSTART:' . gmdate('Ymd\THis', (int) $change['ts'] + $before),
                'TZOFFSETFROM:' . self::utcOffset($before),
                'TZOFFSETTO:' . self::utcOffset((int) $change['offset']),
                'TZNAME:' . self::escape((string) $change['abbr']),
                'END:' . $kind
            );
        }

        $lines[] = 'END:VTIMEZONE';

        return $lines;
    }

    /** Seconds east of UTC as iCalendar's +HHMM (+HHMMSS when it has seconds). */
    private static function utcOffset(int $seconds): string
    {
        $sign    = $seconds < 0 ? '-' : '+';
        $seconds = abs($seconds);
        $offset  = sprintf('%s%02d%02d', $sign, intdiv($seconds, 3600), intdiv($seconds % 3600, 60));

        return $seconds % 60 !== 0 ? $offset . sprintf('%02d', $seconds % 60) : $offset;
    }

    /**
     * When the entry's row last changed, or null with no row (or a
     * timestamp that does not parse). The reconciler writes
     * updated_at with current_time('mysql'), so it is site-local and
     * is read in the site zone.
     */
    private static function entryModified(?CalendarEntry $entry): ?DateTimeImmutable
    {
        $stored = $entry !== null ? trim((string) $entry->updated_at) : '';

        if ($stored === '') {
            return null;
        }

        $modified = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stored, wp_timezone());

        return $modified === false ? null : $modified;
    }

    /**
     * Combine a stored date and time into a zoned instant, or null
     * when either is unusable. Both columns are DATE and TIME, so
     * they parse as-is.
     */
    private static function dateAt(
        string $date,
        string $time,
        DateTimeZone $tz
    ): ?DateTimeImmutable {
        try {
            return new DateTimeImmutable(trim($date . ' ' . $time), $tz);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Format a DateTime to iCal UTC format: YYYYMMDDTHHmmSSZ
     */
    private static function formatUtc(DateTimeImmutable $dt): string
    {
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /**
     * Escape special characters per RFC 5545.
     */
    private static function escape(string $text): string
    {
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace(';', '\;', $text);
        $text = str_replace(',', '\,', $text);
        $text = str_replace("\n", '\n', $text);
        $text = str_replace("\r", '', $text);
        return $text;
    }

    /**
     * The host of every calendar UID, the .ics links' and the
     * calendar rows' (CalendarEntry::uid()) alike. Frozen the first
     * time it is asked for (the 1.1.0 step asks), in UID_HOST_OPTION:
     * a UID is an event's identity in every calendar that holds it,
     * so a site launched from a staging host keeps the UIDs it already
     * issued, and the daily verify does not read the move as drift on
     * every row. A copy of the database keeps the host too, which is
     * harmless: calendar apps scope UIDs per subscription. A home URL
     * with no host is not frozen.
     */
    public static function domain(): string
    {
        $stored = get_option(self::UID_HOST_OPTION, '');
        if (is_string($stored) && $stored !== '') {
            return $stored;
        }

        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        if ($host === '') {
            return 'tssgcrm.local';
        }

        add_option(self::UID_HOST_OPTION, $host, '', true);

        return $host;
    }

    /**
     * Organizer email for the VEVENT.
     *
     * The main mailbox, where a Works Admin has named one (MAIL.md,
     * Part 26): a calendar app answers an invitation to its
     * organizer, and the main mailbox is where the business reads
     * its replies, whoever sent the invitation.
     *
     * With none named it reads the My Profile override only. The
     * invite lands in a client's calendar, so an account with no CRM
     * email falls through to the business address rather than
     * exposing the WordPress login address. Cron and public-context
     * calls have no logged-in user and take the same fallback.
     */
    private static function organizerEmail(): string
    {
        $main = method_exists(Mailboxes::class, 'main') ? Mailboxes::main() : null;

        if ($main !== null && is_email((string) $main->address)) {
            return (string) $main->address;
        }

        $user = wp_get_current_user();

        if ($user->ID) {
            $email = UserSettings::emailOverride($user->ID);

            if ($email !== '') {
                return $email;
            }
        }

        return NotificationService::adminRecipient()?->recipientEmail()
            ?: (string) get_option('admin_email');
    }
}
