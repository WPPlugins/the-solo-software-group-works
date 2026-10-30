<?php
// src/Components/CalendarMonth.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Controllers\Admin\CalendarController;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;

/**
 * A month as six weeks of seven days, with the chosen day's agenda
 * underneath.
 *
 * Three reads, whatever the month holds: the grid's dates, a count
 * per day (one GROUP BY), and the spans alone (multi-day visits and
 * projects) for the bars. A day's rows load only when it is picked,
 * into the panel under the grid.
 *
 * Each cell is a link to that day, so the month works with no
 * script; calendar.js turns the tap into a panel load instead. A
 * cell shows its number and up to three dots, then a plus on a
 * busier day (CalendarWeekStrip::dots(), so the strip and the month
 * mark a day alike), and the grid fits a 390px phone at about 48px a
 * cell. The dots count a day's single-day rows (dayCountsSplit()):
 * a multi-day visit or a project already has its bar across the
 * week, and a month-long project would dot every day. The count
 * beside them on a desktop, and every cell's label, take in every
 * row and the projects running that day, so the number agrees with
 * the day's own list.
 *
 * Span bars are laid out per week by PacksSpanBars, which the Week
 * view's top strip shares: one span per subject, clipped to the
 * week, laned, and placed with custom properties. Two lanes fit;
 * anything past them becomes one "+N" marker on that week. The spans
 * read brings back only the rows a bar starts on (a visit's first
 * day, and its day that opens each later week), which is all the
 * bars need. Past the read's cap a note under the grid says not
 * every span is drawn.
 *
 * The panel's agenda keeps the page's grouping, so a manager on By
 * servicer still sees the picked day grouped after the month
 * reloads.
 *
 * Usage:
 *   <x-tssg.calendar-month :date="$date" :group="$group" />
 */
class CalendarMonth extends Component
{
    use PacksSpanBars;

    public const MAX_LANES = 2;

    public string $date;
    public string $group;
    public string $label;

    /** @var list<string> Weekday names in the site's start-of-week order. */
    public array $weekdays = [];

    /**
     * @var list<array{
     *     style: string,
     *     cells: list<array<string,mixed>>,
     *     bars: list<array<string,mixed>>,
     *     more: ?array<string,mixed>
     * }>
     */
    public array $weeks = [];

    /** Said under the grid when the spans read hit its cap, else ''. */
    public string $truncatedNote = '';

    public function __construct(string $date, string $group = 'time')
    {
        $this->date  = $date;
        $this->group = $group;

        $grid  = CalendarService::monthGrid($date);
        $first = (string) $grid['first'];
        $days  = array_values($grid['days']);
        $after = self::utc($first)->modify('+' . CalendarService::MONTH_CELLS . ' days')->format('Y-m-d');

        $counts = CalendarService::dayCountsSplit($first, $after);
        $spans  = CalendarService::window($first, $after, [
            'spansOnly' => true,
            'limit'     => CalendarService::CAP_WEEK,
        ]);

        $this->label = (string) $grid['label'];

        foreach (array_slice($days, 0, 7) as $day) {
            $this->weekdays[] = wp_date('D', self::utc($day)->getTimestamp(), new \DateTimeZone('UTC'));
        }

        $month    = substr($date, 0, 7);
        $today    = CalendarService::today();
        $subject  = self::spansBySubject($spans['entries']);
        $projects = self::projectDays($subject, $first, $after);

        foreach (array_chunk($days, 7) as $week) {
            $this->weeks[] = $this->week($week, $counts, $projects, $subject, $month, $today);
        }

        if ($spans['truncated']) {
            $this->truncatedNote = 'Not every multi-day item fits on the month. Each day still lists all of its own.';
        }
    }

    public function render(): string
    {
        return 'admin.components.calendar-month';
    }

    /**
     * One week row: its seven cells, the bars across it and the
     * overflow marker, with the lane count the cells pad for.
     *
     * @param list<string>              $week
     * @param array{all: array<string,int>, single: array<string,int>} $counts dayCountsSplit(), projects aside
     * @param array<string,int>         $projects projects running each day
     * @param list<array<string,mixed>> $spans
     */
    private function week(array $week, array $counts, array $projects, array $spans, string $month, string $today): array
    {
        $cells = [];
        foreach ($week as $day) {
            $cells[] = $this->cell(
                $day,
                (int) ($counts['all'][$day] ?? 0),
                (int) ($counts['single'][$day] ?? 0),
                (int) ($projects[$day] ?? 0),
                $month,
                $today
            );
        }

        [$bars, $more] = $this->laneSpans($week, $spans, self::MAX_LANES);

        return [
            'style' => '--cal-bar-rows:' . self::spanRows($bars, $more, self::MAX_LANES),
            'cells' => $cells,
            'bars'  => $bars,
            'more'  => $more,
        ];
    }

    /**
     * One day's cell. $single draws the dots, the bars standing for
     * the rest; $count plus the projects running that day is the
     * number it reads out.
     */
    private function cell(string $day, int $count, int $single, int $projects, string $month, string $today): array
    {
        $timestamp = self::utc($day)->getTimestamp();
        $utc       = new \DateTimeZone('UTC');

        $classes = ['tssg-calendar-month__cell'];
        if ($day === $today) {
            $classes[] = 'is-today';
        }
        if ($day === $this->date) {
            $classes[] = 'is-selected';
        }
        if (substr($day, 0, 7) !== $month) {
            $classes[] = 'is-outside';
        }

        $total     = $count + $projects;
        $countText = $total === 0 ? '' : ($total === 1 ? '1 item' : $total . ' items');

        return [
            'date'      => $day,
            'number'    => wp_date('j', $timestamp, $utc),
            'url'       => CalendarController::dayUrl($day),
            'classes'   => implode(' ', $classes),
            'marks'     => CalendarWeekStrip::dots($single),
            'countText' => $countText,
            'ariaLabel' => wp_date('M j', $timestamp, $utc) . ', ' . ($countText !== '' ? $countText : 'nothing scheduled'),
            'isToday'   => $day === $today,
        ];
    }

    /**
     * How many projects run on each day of [$from, $to), from the
     * spans already read: a project is one span from its first day
     * to its last.
     *
     * @param list<array<string,mixed>> $spans
     * @return array<string,int> Y-m-d => projects
     */
    private static function projectDays(array $spans, string $from, string $to): array
    {
        $days = [];

        foreach ($spans as $span) {
            if ($span['kind'] !== CalendarEntry::KIND_PROJECT) {
                continue;
            }

            $day  = max($span['first'], $from);
            $last = min($span['last'], self::utc($to)->modify('-1 day')->format('Y-m-d'));

            while ($day <= $last) {
                $days[$day] = ($days[$day] ?? 0) + 1;
                $day        = self::utc($day)->modify('+1 day')->format('Y-m-d');
            }
        }

        return $days;
    }

    private static function utc(string $day): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));

        return $date ?: new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
    }
}
