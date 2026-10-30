<?php
// src/ImportExport/CalendarExportService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\ImportExport\Writers\IcsExportWriter;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Service\IcsService;
use TSSG\Works\Settings\Settings;

/**
 * Streams a person's calendar as a one-time .ics file.
 *
 * The same events as their personal feed, in the same staff mapping
 * (CalendarEntry::toIcsEvent()) with their own detail opt-in, so a
 * downloaded copy never names a client the feed would not. The
 * window is the feed's unless the request names a range, and the
 * cap is the feed's too: past FEED_MAX_EVENTS a range running
 * through today leaves out its oldest past rows first, and one
 * wholly past or ahead simply ends.
 *
 * Scopes: own (CAP_FIELD; narrowed by CalendarService to what the
 * person may see, so a Servicer gets the visits they hold) and all
 * (CAP_ADMIN, reached by URL only; nothing links to it).
 */
final class CalendarExportService
{
    public const SCOPES = ['own', 'all'];

    /** The longest range a request may name, from its first day. */
    public const MAX_DAYS = 366;

    // -- Streaming ------------------------------------------------------------

    /**
     * @param string $dataset the one dataset this service streams, 'calendar'
     * @param array  $params  scope, date_from, date_to
     *
     * @throws \RuntimeException with no signed-in person
     * @throws \InvalidArgumentException for any format but ics, or an
     *         unknown scope
     */
    public function stream(string $dataset, string $format, array $params): void
    {
        $userId = get_current_user_id();

        if ($userId <= 0) {
            throw new \RuntimeException('Sign in to export your calendar.');
        }

        if ($format !== 'ics') {
            throw new \InvalidArgumentException('Calendar exports are .ics files.');
        }

        $scope = (string) ($params['scope'] ?? 'own');

        if (!in_array($scope, self::SCOPES, true)) {
            throw new \InvalidArgumentException('Unknown calendar export scope.');
        }

        $range = $this->range($params);

        // The scope goes through as asked: icsEvents() narrows it
        // to the person's boundary, so 'own' is a Servicer's own
        // visits, and 'all' reaches everyone only for a manager
        // (the handler admits it at the admin tier alone).
        $result = CalendarService::icsEvents(
            $userId,
            $scope,
            $range['from'],
            $range['to'],
            CalendarService::FEED_MAX_EVENTS,
            CalendarService::feedDetail($userId)
        );

        $writer = new IcsExportWriter();

        $writer->begin(
            IcsService::filename(trim(Settings::companyName() . ' calendar ' . current_time('Y-m-d'))),
            CalendarService::feedName($userId)
        );

        foreach ($result['events'] as $event) {
            $writer->event($event);
        }

        $writer->finish();
        exit;
    }

    /**
     * The days to export, [from, to). A request naming both ends,
     * first no later than last, gets those days inclusive; anything
     * else gets the feed's window. Either way the range stops
     * MAX_DAYS after it starts.
     *
     * @return array{from: string, to: string}
     */
    private function range(array $params): array
    {
        $first = $this->day((string) ($params['date_from'] ?? ''));
        $last  = $this->day((string) ($params['date_to'] ?? ''));

        if ($first !== null && $last !== null && $first <= $last) {
            $from = $first;
            $to   = $last->modify('+1 day');
        } else {
            $window = CalendarService::feedWindow();
            $from   = $this->day($window['from']);
            $to     = $this->day($window['to']);

            if ($from === null || $to === null) {
                return $window;
            }
        }

        $limit = $from->modify('+' . self::MAX_DAYS . ' days');

        if ($to > $limit) {
            $to = $limit;
        }

        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
    }

    /** A real Y-m-d date as midnight UTC, or null. UTC keeps day sums clear of DST. */
    private function day(string $date): ?DateTimeImmutable
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            return null;
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        return $day === false ? null : $day;
    }
}
