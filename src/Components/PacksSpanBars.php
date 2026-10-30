<?php
// src/Components/PacksSpanBars.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;

/**
 * PacksSpanBars -- multi-day items as bars across a week, shared by
 * each week of the Month view and the Week view's top strip.
 *
 * A visit has one row per day; spansBySubject() gathers a subject's
 * rows into a single first-to-last span, keeping each row's entry id
 * by its day. A project already is one. laneSpans() clips each span
 * to the week, marks where it carries on from the week before or
 * into the next, and gives it the lowest lane free by its first
 * column. The caller says how many lanes fit; anything past them
 * becomes one "+N" marker on that week, opening the first span it
 * stands for. Bars are placed with CSS custom properties:
 *
 *   --cal-from  the column the bar starts in, 1 to 7
 *   --cal-span  columns it covers
 *   --cal-row   its lane, from 1
 *
 * and drawn by calendar.css's .tssg-calendar-bar, the same in both
 * views; each view's own container sets the row height.
 *
 * Usage:
 *   use PacksSpanBars;
 *
 *   $spans         = self::spansBySubject($entries);
 *   [$bars, $more] = $this->laneSpans($weekDays, $spans, 2);
 */
trait PacksSpanBars
{
    /**
     * One span per subject. A visit's rows collapse into its
     * first-to-last days, keeping each row's entry id by its day, so
     * a bar opens today's row while the span runs today, else the
     * row for the first day it shows (openingId()); a project's
     * single row is its own span.
     *
     * @param CalendarEntry[] $entries
     * @return list<array<string,mixed>>
     */
    protected static function spansBySubject(array $entries): array
    {
        $spans = [];

        foreach ($entries as $entry) {
            $display = $entry->display();
            $key     = $display['kind'] . ':' . $display['subjectId'];

            if (!isset($spans[$key])) {
                $first = (string) ($display['firstDay'] ?: $display['date']);
                $last  = (string) ($display['lastDay'] ?: $display['date']);

                $spans[$key] = [
                    'entryId'   => (int) $display['id'],
                    'kind'      => (string) $display['kind'],
                    'kindLabel' => (string) $display['kindLabel'],
                    'title'     => (string) $display['title'],
                    'muted'     => (bool) $display['muted'],
                    'first'     => $first,
                    'last'      => max($first, $last),
                    'ids'       => [],
                ];
            }

            $spans[$key]['ids'][(string) $display['date']] = (int) $display['id'];
        }

        foreach ($spans as &$span) {
            $span['range'] = self::spanRange($span['first'], $span['last']);
        }
        unset($span);

        return array_values($spans);
    }

    /**
     * Bars for one week, laned greedily, and the marker for any that
     * did not fit. Each opens openingId()'s row.
     *
     * @param list<string>              $week  its seven days, Y-m-d
     * @param list<array<string,mixed>> $spans spansBySubject()
     * @return array{0: list<array<string,mixed>>, 1: ?array<string,mixed>}
     */
    protected function laneSpans(array $week, array $spans, int $maxLanes): array
    {
        $weekStart = $week[0];
        $weekEnd   = $week[6];
        $today     = CalendarService::today();
        $segments  = [];

        foreach ($spans as $span) {
            if ($span['last'] < $weekStart || $span['first'] > $weekEnd) {
                continue;
            }

            $from = max($span['first'], $weekStart);
            $to   = min($span['last'], $weekEnd);

            $segments[] = $span + [
                'from'   => self::spanDaysBetween($weekStart, $from) + 1,
                'length' => self::spanDaysBetween($from, $to) + 1,
                'before' => $span['first'] < $weekStart,
                'after'  => $span['last'] > $weekEnd,
                'onDay'  => self::openingId($span, $from, $today),
            ];
        }

        // Earliest first, and the longer of two that start together,
        // so a long span keeps the top lane across the week.
        usort($segments, static fn (array $a, array $b): int =>
            [$a['from'], -$a['length']] <=> [$b['from'], -$b['length']]);

        $laneEnds = [];
        $bars     = [];
        $hidden   = [];

        foreach ($segments as $segment) {
            $lane = null;
            foreach ($laneEnds as $index => $end) {
                if ($end < $segment['from']) {
                    $lane = $index;
                    break;
                }
            }
            $lane ??= count($laneEnds);
            $laneEnds[$lane] = $segment['from'] + $segment['length'] - 1;

            if ($lane >= $maxLanes) {
                $hidden[] = $segment;
                continue;
            }

            $bars[] = self::spanBar($segment, $lane + 1);
        }

        $more = null;
        if ($hidden !== []) {
            $count = count($hidden);
            $more  = [
                'entryId'   => (int) $hidden[0]['onDay'],
                'label'     => '+' . $count,
                'ariaLabel' => $count . ' more ongoing this week. Opens ' . $hidden[0]['title'] . '.',
                'style'     => '--cal-from:' . $hidden[0]['from'] . ';--cal-span:1;--cal-row:' . ($maxLanes + 1),
            ];
        }

        return [$bars, $more];
    }

    /** The lanes a week's bars and marker take: what its container pads for. */
    protected static function spanRows(array $bars, ?array $more, int $maxLanes): int
    {
        $rows = 0;
        foreach ($bars as $bar) {
            $rows = max($rows, $bar['row']);
        }

        return $more !== null ? $maxLanes + 1 : $rows;
    }

    /**
     * The row a bar or '+N' marker opens. While the span runs today
     * and the read holds today's row, today's, so the sheet reads
     * "Day 4 of 10" from every bar of the span, as the agenda and
     * the widget do today; otherwise the first day the bar shows.
     */
    private static function openingId(array $span, string $from, string $today): int
    {
        if ($span['first'] <= $today && $today <= $span['last'] && isset($span['ids'][$today])) {
            return (int) $span['ids'][$today];
        }

        return (int) ($span['ids'][$from] ?? $span['entryId']);
    }

    private static function spanBar(array $segment, int $row): array
    {
        $classes = [
            'tssg-calendar-bar',
            'tssg-calendar-bar--' . sanitize_html_class($segment['kind']),
        ];
        if ($segment['before']) {
            $classes[] = 'tssg-calendar-bar--continues-before';
        }
        if ($segment['after']) {
            $classes[] = 'tssg-calendar-bar--continues-after';
        }
        if ($segment['muted']) {
            $classes[] = 'is-muted';
        }

        return [
            'entryId'   => (int) $segment['onDay'],
            'title'     => $segment['title'],
            'classes'   => implode(' ', $classes),
            'style'     => sprintf('--cal-from:%d;--cal-span:%d;--cal-row:%d', $segment['from'], $segment['length'], $row),
            'row'       => $row,
            'ariaLabel' => $segment['kindLabel'] . ': ' . $segment['title'] . ', ' . $segment['range'] . '.',
        ];
    }

    /** 'Oct 9 – Oct 18'. */
    private static function spanRange(string $first, string $last): string
    {
        $utc = new \DateTimeZone('UTC');

        return wp_date('M j', self::spanDay($first)->getTimestamp(), $utc)
            . ' – ' . wp_date('M j', self::spanDay($last)->getTimestamp(), $utc);
    }

    private static function spanDaysBetween(string $from, string $to): int
    {
        return (int) self::spanDay($from)->diff(self::spanDay($to))->format('%r%a');
    }

    /** A Y-m-d day as midnight UTC: only the calendar date matters. */
    private static function spanDay(string $day): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));

        return $date ?: new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
    }
}
