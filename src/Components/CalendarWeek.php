<?php
// src/Components/CalendarWeek.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\CalendarController;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Utils\FormatUtils;

/**
 * One week: seven columns of the Day view's hour grid on a desktop,
 * the week strip and the picked day's list on a phone.
 *
 * The week runs from the site's first day of the week, as the month's
 * rows do, and is read in one window. Its rows split three ways:
 *
 *   spans    multi-day visits and projects, drawn once as bars
 *            across the top (PacksSpanBars, as the month draws them)
 *            rather than repeated in every column they cover
 *   anytime  each day's untimed rows, in a row of their own above
 *            the grid; past ANYTIME_SHOWN a day folds the rest into
 *            a native <details>
 *   timed    each day's timed rows, laned in its own column
 *            (PacksTimeLanes, as Day lanes them) on one grid sized
 *            for the whole week, so the columns line up
 *
 * A column is two lanes wide at most; a busier hour keeps its "+N"
 * chip, and each column is its own [data-calendar-grid], so the
 * chips and the now line work as they do on Day. Each heading links
 * to that day's Day view and carries the '+' from today on.
 *
 * Below 783px the grid is not drawn. The phone gets the dashboard
 * widget's strip, its pills linking to each day of this week, and
 * the picked day's agenda under it; calendar.js swaps that panel
 * through the range route's 'day' part, so a tap is one small read.
 * The window's rows give the strip its dots, so the phone costs one
 * more read only for the panel.
 *
 * By servicer is a list and the agenda's job, as on Day: the week
 * hands a seven-day agenda the grouping and skips its own read.
 *
 * Usage:
 *   <x-tssg.calendar-week :date="$date" :group="$group" />
 */
class CalendarWeek extends Component
{
    use PacksTimeLanes;
    use PacksSpanBars;

    /** Item lanes a column draws side by side; more go to its chip. */
    public const COLUMN_LANES = 2;

    /** Bar lanes across the top; more become one "+N" marker. */
    public const SPAN_LANES = 3;

    /** Untimed rows a column lists before it folds the rest. */
    public const ANYTIME_SHOWN = 3;

    public string $date;
    public string $weekStart;
    public string $label;
    public bool   $canGroup;
    public bool   $grouped;

    /**
     * The seven columns, in order: the heading's parts, the untimed
     * rows (shown, then folded), and the timed rows laned on the
     * grid with their chips and the now line.
     *
     * @var list<array<string, mixed>>
     */
    public array $columns = [];

    /** Whether any day has an untimed row, so the Anytime row is drawn. */
    public bool $hasAnytime = false;

    /** @var list<array<string, mixed>> */
    public array $bars = [];

    /** @var array<string, mixed>|null */
    public ?array $more = null;

    public string $barStyle = '';

    /** The phone's strip: CalendarWeekStrip::daysFor(), as links. */
    public array $stripDays = [];

    public string $hiddenNote    = '';
    public bool   $visitsLocked  = false;
    public string $truncatedNote = '';

    public function __construct(string $date, string $group = 'time')
    {
        $viewerId = get_current_user_id();
        $range    = CalendarService::rangeFor(CalendarService::VIEW_WEEK, $date);

        $this->date      = (string) $range['date'];
        $this->weekStart = (string) $range['from'];
        $this->label     = 'Week of ' . $range['label'];

        // By servicer needs Everyone on the scope pill, so the
        // Team feature: Day's rule.
        $this->canGroup = CalendarService::hasScopeChoice($viewerId)
            && Access::canViewAllSchedules($viewerId)
            && CalendarService::prefs($viewerId)['scope'] === CalendarService::SCOPE_ALL;
        $this->grouped  = $this->canGroup && $group === CalendarAgenda::GROUP_SERVICER;

        // The grouped list is the agenda's to draw, from its own window.
        if ($this->grouped) {
            return;
        }

        $window = CalendarService::window($range['from'], $range['to'], [
            'limit' => CalendarService::CAP_WEEK,
        ]);

        $days   = [];
        $spans  = [];
        $single = [];

        for ($i = 0; $i < 7; $i++) {
            $days[] = self::addDays($range['from'], $i);
        }

        foreach ($window['entries'] as $entry) {
            $shown = $entry->display();

            if ($shown['kind'] === CalendarEntry::KIND_PROJECT || $shown['multiDay']) {
                $spans[] = $entry;
            } else {
                $single[] = $entry;
            }
        }

        $parts = [];
        $timed = [];
        foreach ($days as $day) {
            $parts[$day] = CalendarService::partitionDay($single, $day);
            $timed       = array_merge($timed, $parts[$day]['timed']);
        }

        $this->sizeGrid($timed);
        $this->drawRail();

        $canAdd = CalendarController::addOptions($viewerId)['any'];
        $today  = CalendarService::today();

        foreach ($days as $day) {
            $this->columns[] = $this->column($day, $parts[$day], $canAdd && $day >= $today, $day === $today);
        }

        [$this->bars, $this->more] = $this->laneSpans($days, self::spansBySubject($spans), self::SPAN_LANES);
        $this->barStyle = '--cal-bar-rows:' . self::spanRows($this->bars, $this->more, self::SPAN_LANES);

        $this->stripDays = CalendarWeekStrip::daysFor(
            $range['from'],
            $this->date,
            $window['truncated']
                ? CalendarService::dayCounts($range['from'], $range['to'])
                : self::countByDay($window['entries']),
            $spans,
            true
        );

        if ($window['entries'] === []) {
            $this->hiddenNote = CalendarService::hiddenNote($viewerId);
        }

        $this->visitsLocked = CalendarService::visitsLocked();

        // Rows come in start order, so a cut read is missing the
        // week's later days; the phone's day panel reads its own day
        // and is whole either way.
        if ($window['truncated']) {
            $this->truncatedNote = CalendarAgenda::capNoteFor(
                (int) $window['total'] - count($window['entries']),
                $viewerId
            );
        }
    }

    public function render(): string
    {
        return 'admin.components.calendar-week';
    }

    /**
     * One day's column: its heading, its untimed rows and its timed
     * rows laned on the week's grid.
     *
     * @param array{ongoing: CalendarEntry[], anytime: CalendarEntry[], timed: CalendarEntry[]} $parts
     */
    private function column(string $day, array $parts, bool $canAdd, bool $isToday): array
    {
        [$items, $chips] = $this->laneDay(self::byStartThenEnd($parts['timed']), self::COLUMN_LANES);

        $anytime = array_values($parts['anytime']);

        $this->hasAnytime = $this->hasAnytime || $anytime !== [];

        $label = FormatUtils::date($day, 'D M j');

        return [
            'date'        => $day,
            'weekday'     => FormatUtils::date($day, 'D'),
            'number'      => FormatUtils::date($day, 'j'),
            'isToday'     => $isToday,
            'dayUrl'      => add_query_arg('view', CalendarService::VIEW_DAY, CalendarController::dayUrl($day)),
            'dayLabel'    => 'Open ' . $label,
            'addDate'     => $canAdd ? $day : '',
            'addLabel'    => $label,
            'anytime'     => array_slice($anytime, 0, self::ANYTIME_SHOWN),
            'anytimeMore' => array_slice($anytime, self::ANYTIME_SHOWN),
            'moreLabel'   => count($anytime) > self::ANYTIME_SHOWN
                ? '+' . (count($anytime) - self::ANYTIME_SHOWN) . ' more'
                : '',
            'items'       => $items,
            'chips'       => $chips,
            'nowStyle'    => $this->nowStyleFor($day),
        ];
    }

    /**
     * Rows per day from the window, projects aside, as
     * CalendarService::dayCounts() counts them in the database: a
     * multi-day visit counts on each of its days.
     *
     * @param CalendarEntry[] $entries
     * @return array<string, int>
     */
    private static function countByDay(array $entries): array
    {
        $counts = [];

        foreach ($entries as $entry) {
            $shown = $entry->display();

            if ($shown['kind'] !== CalendarEntry::KIND_PROJECT) {
                $counts[$shown['date']] = ($counts[$shown['date']] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private static function addDays(string $day, int $days): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'))
            ?: new \DateTimeImmutable('today', new \DateTimeZone('UTC'));

        return $date->modify('+' . $days . ' days')->format('Y-m-d');
    }
}
