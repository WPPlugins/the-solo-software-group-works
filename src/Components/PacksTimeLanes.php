<?php
// src/Components/PacksTimeLanes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;

/**
 * PacksTimeLanes -- the hour grid's layout, shared by the Day view
 * and each column of the Week view.
 *
 * Everything positional is worked out here and handed to the view
 * as CSS custom properties, so the grid draws itself with no script:
 *
 *   --cal-top     minutes from the top of the grid
 *   --cal-span    minutes long
 *   --cal-lane    0-based lane within its cluster
 *   --cal-lanes   lanes in that cluster
 *   --cal-gutter  1 in a cluster that has a "+N" chip, which takes a
 *                 narrow column at the right edge
 *
 * Lanes. Timed items are sorted by start, then end, and split into
 * clusters: runs where each item overlaps the run so far. Inside a
 * cluster each item takes the lowest lane that is free by its start.
 * The caller says how many lanes are drawn. A cluster that needs
 * more keeps its lanes and leaves the rest to a "+N" chip in the
 * chip column, running from the first of them to the end of the
 * last; it opens a list of the items it stands for, each a row that
 * opens its own sheet. Items are laid out at no less than half an
 * hour, the shortest block that holds a line of text, so two short
 * visits a quarter hour apart sit side by side rather than on top of
 * each other.
 *
 * The grid runs from 7 AM to 7 PM, stretched to whole hours around
 * anything earlier or later. On today it carries the now line.
 *
 * Usage:
 *   use PacksTimeLanes;
 *
 *   $this->sizeGrid($timed);
 *   [$items, $chips] = $this->laneDay(self::byStartThenEnd($timed), 3);
 *   $this->drawRail();
 *   $nowStyle = $this->nowStyleFor($date);
 */
trait PacksTimeLanes
{
    /** Grid bounds in minutes, before stretching to fit. */
    public const GRID_FROM = 7 * 60;
    public const GRID_TO   = 19 * 60;

    /** Shortest block, in minutes, for laying items out. */
    public const MIN_BLOCK = 30;

    public int    $gridStart = self::GRID_FROM;
    public int    $gridEnd   = self::GRID_TO;
    public string $gridStyle = '';

    /** @var list<array{label: string, style: string}> */
    public array $hours = [];

    /**
     * 7 AM to 7 PM, opened out to the hour before the earliest start
     * and the hour after the latest end. The Week view sizes one grid
     * for all seven days, so its columns line up.
     *
     * @param CalendarEntry[] $timed
     */
    protected function sizeGrid(array $timed): void
    {
        $start = self::GRID_FROM;
        $end   = self::GRID_TO;

        foreach ($timed as $entry) {
            $display = $entry->display();
            $start   = min($start, intdiv((int) $display['startMinutes'], 60) * 60);
            $end     = max($end, (int) ceil(self::drawnEnd($display) / 60) * 60);
        }

        $this->gridStart = $start;
        $this->gridEnd   = min(1440, $end);
        $this->gridStyle = '--cal-minutes:' . ($this->gridEnd - $this->gridStart);
    }

    /** One label per hour down the rail. */
    protected function drawRail(): void
    {
        for ($minute = $this->gridStart; $minute < $this->gridEnd; $minute += 60) {
            $this->hours[] = [
                'label' => gmdate('g A', $minute * 60),
                'style' => '--cal-top:' . ($minute - $this->gridStart),
            ];
        }
    }

    /**
     * One day's timed items laid out on the grid sizeGrid() set:
     * every item with its position and, when a chip stands in for it,
     * that chip's index (else null), and the chips, indexed from 0
     * within the day.
     *
     * @param CalendarEntry[] $timed sorted by start, then end
     * @return array{0: list<array{entry: CalendarEntry, style: string, chip: ?int}>, 1: list<array{index: int, label: string, ariaLabel: string, style: string}>}
     */
    protected function laneDay(array $timed, int $maxLanes): array
    {
        $items      = [];
        $chips      = [];
        $cluster    = [];
        $clusterEnd = 0;

        foreach ($timed as $entry) {
            $display = $entry->display();

            if ($cluster !== [] && (int) $display['startMinutes'] >= $clusterEnd) {
                $this->placeCluster($cluster, $maxLanes, $items, $chips);
                $cluster = [];
            }

            $clusterEnd = $cluster === []
                ? self::drawnEnd($display)
                : max($clusterEnd, self::drawnEnd($display));
            $cluster[] = $entry;
        }

        if ($cluster !== []) {
            $this->placeCluster($cluster, $maxLanes, $items, $chips);
        }

        return [$items, $chips];
    }

    /**
     * The now line on today, inside the grid only, else ''. Measured
     * from the top of the grid, like every other position;
     * calendar.js moves it along from data-calendar-grid-start.
     */
    protected function nowStyleFor(string $date): string
    {
        if ($date !== CalendarService::today()) {
            return '';
        }

        $now = (int) current_time('G') * 60 + (int) current_time('i');

        return $now >= $this->gridStart && $now <= $this->gridEnd
            ? '--cal-now:' . ($now - $this->gridStart)
            : '';
    }

    /**
     * @param CalendarEntry[] $timed
     * @return CalendarEntry[]
     */
    protected static function byStartThenEnd(array $timed): array
    {
        usort($timed, static function (CalendarEntry $a, CalendarEntry $b): int {
            $left  = $a->display();
            $right = $b->display();

            return [(int) $left['startMinutes'], (int) $left['endMinutes']]
                <=> [(int) $right['startMinutes'], (int) $right['endMinutes']];
        });

        return $timed;
    }

    /** Where an item stops taking room on the grid. */
    protected static function drawnEnd(array $display): int
    {
        return max((int) $display['endMinutes'], (int) $display['startMinutes'] + self::MIN_BLOCK);
    }

    /**
     * Lowest free lane for each item. When the cluster needs more
     * lanes than fit, the items past the last lane are left to a
     * chip (and to the phone list, which shows them all), and the
     * cluster's lanes make room for the chip column.
     *
     * @param CalendarEntry[] $cluster
     */
    private function placeCluster(array $cluster, int $maxLanes, array &$items, array &$chips): void
    {
        $laneEnds = [];
        $placed   = [];

        foreach ($cluster as $entry) {
            $display = $entry->display();
            $start   = (int) $display['startMinutes'];
            $lane    = null;

            foreach ($laneEnds as $index => $laneEnd) {
                if ($laneEnd <= $start) {
                    $lane = $index;
                    break;
                }
            }

            $lane ??= count($laneEnds);
            $laneEnds[$lane] = self::drawnEnd($display);
            $placed[] = [$entry, $lane];
        }

        $overflow = count($laneEnds) > $maxLanes;
        $lanes    = min(count($laneEnds), $maxLanes);
        $hidden   = [];
        $chip     = count($chips);

        foreach ($placed as [$entry, $lane]) {
            $display  = $entry->display();
            $isHidden = $lane >= $maxLanes;

            $items[] = [
                'entry' => $entry,
                'style' => $this->position(
                    (int) $display['startMinutes'],
                    (int) $display['endMinutes'],
                    min($lane, $maxLanes - 1),
                    $lanes,
                    $overflow
                ),
                'chip'  => $isHidden ? $chip : null,
            ];

            if ($isHidden) {
                $hidden[] = $entry;
            }
        }

        if ($hidden !== []) {
            $chips[] = $this->chip($hidden, $chip);
        }
    }

    /**
     * The "+N" chip, in the chip column from the first item it
     * stands for to the end of the last, so the time it covers reads
     * as booked. It opens a list of those items, each a row that
     * opens its own sheet. The rows are already on the page, hidden
     * on the grid, so calendar.js copies them into the list on its
     * first open and the chip itself ships none.
     *
     * @param CalendarEntry[] $hidden in start order
     */
    private function chip(array $hidden, int $index): array
    {
        $start = (int) $hidden[0]->display()['startMinutes'];
        $end   = $start;

        foreach ($hidden as $entry) {
            $end = max($end, self::drawnEnd($entry->display()));
        }

        $count = count($hidden);

        return [
            'index'     => $index,
            'label'     => '+' . $count,
            'ariaLabel' => $count === 1 ? '1 more at this time' : $count . ' more at this time',
            'style'     => sprintf('--cal-top:%d;--cal-span:%d', $start - $this->gridStart, $end - $start),
        ];
    }

    private function position(int $start, int $end, int $lane, int $lanes, bool $gutter): string
    {
        return sprintf(
            '--cal-top:%d;--cal-span:%d;--cal-lane:%d;--cal-lanes:%d',
            $start - $this->gridStart,
            max(0, $end - $start),
            $lane,
            max(1, $lanes)
        ) . ($gutter ? ';--cal-gutter:1' : '');
    }
}
