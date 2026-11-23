<?php
// src/Components/CalendarDashboardWidget.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Controllers\Admin\CalendarController;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Utils\FormatUtils;

/**
 * The calendar collapsed onto the dashboard: one day of the
 * viewer's schedule inside its week, with the page a tap away.
 *
 *   Header     "Today · Mon Oct 12", ‹ › to step a day, the scope
 *              pill (when there is a choice) and Open calendar
 *   Week       seven day pills with count dots (CalendarWeekStrip)
 *   Ongoing    up to two pinned span lines ("Deck rebuild · Day 4
 *              of 10 · ends Oct 18"), then "+N ongoing"
 *   Timed      up to six one-line rows, then "+N more today"
 *   Anytime    untimed items folded into one "Anytime (n)"
 *   Footer     "3 visits need a completed log", and for a manager
 *              looking at everyone today, the team line
 *
 * An empty day says so and names what comes next.
 *
 * Self-resolving, like the feedback widget: the dashboard's calendar
 * panel (partials.dashboard-calendar, DashboardController::calendar())
 * drops in <x-tssg.calendar-dashboard-widget /> and the constructor
 * reads everything. One week window covers the projects and the day (the
 * selected day always falls inside its own week), and one grouped
 * count gives the strip its dots; then the needs-log count, and the
 * team line or the next item only where they show: about six
 * queries with the priming in a normal week. A week past CAP_WEEK
 * rows is cut from its later days, so then the day is read on its
 * own (CAP_DAY) and the projects on their own, and the dots still
 * come from the count: two queries more, and nothing on a later
 * day goes missing. Fully server-rendered; nothing loads by AJAX on
 * arrival.
 *
 * Stepping a day or picking a pill reloads only the body, through
 * CalendarHandler's range route with view=widget, which renders
 * this component with $bodyOnly: the same markup minus the root and
 * the detail sheet, which stay put.
 *
 * No shouldShow(): the dashboard is a field-tier page and every
 * field-tier account has a schedule.
 *
 * A viewer who may add anything gets the '+' beside the steps, on
 * today or a later day. It sits in the body, so it follows the day
 * the viewer steps to, and opens the same add menu the Calendar
 * page has, which the root carries with the modals it leads to: a
 * visit or meeting booked from the dashboard saves in place and the
 * body re-renders.
 *
 * Usage:
 *   <x-tssg.calendar-dashboard-widget />
 *   <x-tssg.calendar-dashboard-widget :date="$date" :body-only="true" />
 */
class CalendarDashboardWidget extends Component
{
    /** Span lines shown before "+N ongoing". */
    public const ONGOING_SHOWN = 2;

    /** Timed rows shown before "+N more today". */
    public const TIMED_SHOWN = 6;

    public string $date;
    public bool   $bodyOnly;

    /** 'Today · Mon Oct 12', and the days the arrows step to. */
    public string $label;
    public string $prevDate;
    public string $nextDate;

    /** The Calendar page opened on the selected day. */
    public string $dayUrl;

    /** CalendarController::addOptions() for the viewer. */
    public array $add;

    /** The day the '+' adds to ('' for no '+'), and that day in words. */
    public string $addDate  = '';
    public string $addLabel = '';

    /** CalendarWeekStrip's days. */
    public array $weekDays = [];

    /** @var CalendarEntry[] */
    public array  $ongoing     = [];
    public string $ongoingMore = '';

    /** @var CalendarEntry[] */
    public array  $timed     = [];
    public string $timedMore = '';

    /** @var CalendarEntry[] */
    public array  $anytime      = [];
    public string $anytimeLabel = '';

    /**
     * Unfolded when nothing timed competes for the room and the fold
     * is short: at most TIMED_SHOWN rows, the room the timed list
     * would have taken. A longer one stays closed as "Anytime (n)",
     * so a day of a hundred tasks does not push the tiles off the
     * page.
     */
    public bool $anytimeOpen = false;

    public bool   $isEmpty   = false;
    public string $emptyText = '';

    /**
     * Under an empty day, the layers the viewer switched off on the
     * calendar ('Visits are hidden. ...'): they apply here too, and
     * the widget has no Show menu to say so.
     */
    public string $hiddenText = '';

    /**
     * A Servicer on a lapsed license: every visit is hidden, so an
     * empty day says why, through a partial the free build strips.
     */
    public bool $visitsLocked = false;
    public string $nextText  = '';
    public string $nextUrl   = '';

    public string $needsLogText = '';
    public string $needsLogUrl  = '';
    public string $teamText     = '';

    /**
     * "2 unassigned today" beside the team line, or ''. A button
     * that turns the scope pill to Unassigned, where they are listed.
     */
    public string $unassignedText = '';

    public bool   $hasFooter    = false;

    public function __construct(string $date = '', bool $bodyOnly = false)
    {
        $range = CalendarService::rangeFor(
            CalendarService::VIEW_WIDGET,
            $date !== '' ? $date : CalendarService::today()
        );

        $this->date     = $range['date'];
        $this->bodyOnly = $bodyOnly;
        $this->label    = $range['label'];
        $this->prevDate = $range['prev'];
        $this->nextDate = $range['next'];
        $this->dayUrl   = CalendarController::dayUrl($this->date);
        $this->add      = CalendarController::addOptions(get_current_user_id());

        $isToday = $this->date === $range['today'];

        if ($this->add['any'] && $this->date >= $range['today']) {
            $this->addDate  = $this->date;
            $this->addLabel = FormatUtils::date($this->date, 'D M j');
        }

        // The viewer's own scope and layers, from their prefs. The
        // week is read unprimed: the strip needs only the projects'
        // first and last days, and only the selected day is drawn,
        // so only its rows are primed (dayOf()).
        $window = CalendarService::window($range['from'], $range['to'], [
            'limit' => CalendarService::CAP_WEEK,
            'prime' => false,
            'count' => false,
        ]);

        $projects = $window['entries'];

        if (!$window['truncated']) {
            $day = ['entries' => self::dayOf($window['entries'], $this->date), 'truncated' => false, 'total' => 0];
        } else {
            // Rows are read oldest first, so the cut fell on the
            // week's later days: read the projects and the selected
            // day on their own rather than from what is left.
            $projects = self::weekProjects($range['from'], $range['to']);
            self::cacheProjectLeads($projects);

            $day = CalendarService::window($this->date, self::nextDay($this->date), [
                'limit'      => CalendarService::CAP_DAY,
                'timedFirst' => true,
            ]);
        }

        $this->weekDays = CalendarWeekStrip::daysFor(
            $range['from'],
            $this->date,
            CalendarService::dayCounts($range['from'], $range['to']),
            $projects
        );

        $this->buildDay(
            $day['entries'],
            $isToday,
            $day['truncated'] ? $day['total'] - count($day['entries']) : 0
        );
        $this->buildFooter($isToday);
    }

    public function render(): string
    {
        return 'admin.components.calendar-dashboard-widget';
    }

    /**
     * The selected day, split the way CalendarService draws a day,
     * each part cut to what the widget has room for. An empty day
     * reads the next item instead, which costs one more window only
     * on the days that need it.
     *
     * $unread is what a day read past CAP_DAY left out: the day is
     * read timed first, so these are its later untimed rows, never a
     * timed one, counted in "+N more".
     *
     * @param CalendarEntry[] $entries
     */
    private function buildDay(array $entries, bool $isToday, int $unread = 0): void
    {
        $parts    = CalendarService::partitionDay($entries, $this->date);
        $dayLabel = FormatUtils::date($this->date, 'D M j');

        $this->ongoing = array_slice($parts['ongoing'], 0, self::ONGOING_SHOWN);
        $hidden        = count($parts['ongoing']) - count($this->ongoing);
        if ($hidden > 0) {
            $this->ongoingMore = '+' . $hidden . ' ongoing';
        }

        $this->timed = array_slice($parts['timed'], 0, self::TIMED_SHOWN);
        $hidden      = count($parts['timed']) - count($this->timed) + max(0, $unread);
        if ($hidden > 0) {
            $this->timedMore = '+' . $hidden . ' more ' . ($isToday ? 'today' : 'on ' . $dayLabel);
        }

        $this->anytime = $parts['anytime'];
        if ($this->anytime !== []) {
            $this->anytimeLabel = 'Anytime (' . count($this->anytime) . ')';
            $this->anytimeOpen  = $this->timed === [] && count($this->anytime) <= self::TIMED_SHOWN;
        }

        $this->isEmpty = $parts['ongoing'] === [] && $parts['timed'] === [] && $parts['anytime'] === [];

        if (!$this->isEmpty) {
            return;
        }

        $this->emptyText  = $isToday ? 'Nothing today.' : 'Nothing on ' . $dayLabel . '.';
        $this->hiddenText = CalendarService::hiddenNote(get_current_user_id(), false);

        $this->visitsLocked = CalendarService::visitsLocked();

        $next = CalendarService::nextAfter($this->date);

        if ($next !== null) {
            $shown = $next->display();

            $this->nextText = implode(' · ', array_filter([
                (string) $shown['dateLabel'],
                $shown['allDay'] ? '' : (string) $shown['startLabel'],
                (string) $shown['title'],
            ], static fn (string $part) => $part !== ''));
            $this->nextUrl = CalendarController::dayUrl((string) $shown['date']);
        }
    }

    /**
     * The muted lines under the day. The needs-log line counts
     * visits the viewer can act on, whatever day is showing, and
     * opens the calendar on the earliest of them. The team line is
     * a manager's look at everyone today, so it shows on today only.
     */
    private function buildFooter(bool $isToday): void
    {
        $needsLog = CalendarService::needsLog();
        $pending  = (int) $needsLog['count'];

        if ($pending > 0) {
            $this->needsLogText = $pending === 1
                ? '1 visit needs a completed log'
                : $pending . ' visits need a completed log';
            // In the agenda, whatever view was used last: its 14 days
            // from the earliest reach yesterday, so every counted
            // visit is on screen (CalendarController::requestedView()).
            $this->needsLogUrl = add_query_arg(
                'view',
                CalendarService::VIEW_AGENDA,
                CalendarController::dayUrl((string) $needsLog['earliest'])
            );
        }

        $team = $isToday ? CalendarService::teamToday() : null;

        if ($team !== null) {
            // A day with more timed rows than the read cap finds
            // only some of its overlaps, so the count is a lower
            // bound.
            $overlaps = (int) $team['overlaps'];
            $overlapText = $team['partial']
                ? $overlaps . '+ overlaps'
                : self::plural($overlaps, 'overlap', 'overlaps');

            $this->teamText = 'Team today: ' . implode(' · ', [
                self::plural((int) $team['visits'], 'visit', 'visits'),
                $overlapText,
                $pending === 1 ? '1 needs a log' : $pending . ' need logs',
            ]);

            if ((int) $team['unassigned'] > 0) {
                $this->unassignedText = (int) $team['unassigned'] . ' unassigned today';
            }
        }

        $this->hasFooter = $this->needsLogText !== '' || $this->teamText !== '';
    }

    /**
     * The rows of an unprimed week that the selected day draws, as
     * CalendarService::partitionDay() picks them: those dated that
     * day, and the projects running through it (display() is asked
     * of project rows only; it needs no priming for their days).
     * They are then primed and their overlaps marked, as window()
     * would have done for the whole week.
     *
     * @param CalendarEntry[] $entries
     * @return CalendarEntry[]
     */
    private static function dayOf(array $entries, string $date): array
    {
        self::cacheProjectLeads($entries);

        $rows = [];

        foreach ($entries as $entry) {
            if ((string) $entry->kind === CalendarEntry::KIND_PROJECT) {
                $shown = $entry->display();
                if ($shown['date'] === $date || ($shown['firstDay'] < $date && $date <= $shown['lastDay'])) {
                    $rows[] = $entry;
                }
            } elseif ($entry->day() === $date) {
                $rows[] = $entry;
            }
        }

        CalendarEntry::primeDisplay($rows, get_current_user_id(), CalendarService::today());
        CalendarService::markOverlaps($rows);

        return $rows;
    }

    /**
     * Load the leads of a week's project rows in one read before
     * display() is asked of them unprimed: it names each row's
     * person, which would otherwise read one lead's user meta at a
     * time. primeDisplay() later skips the ids already cached.
     *
     * @param CalendarEntry[] $entries
     */
    private static function cacheProjectLeads(array $entries): void
    {
        $ids = [];

        foreach ($entries as $entry) {
            if ((string) $entry->kind === CalendarEntry::KIND_PROJECT && (int) $entry->user_id > 0) {
                $ids[(int) $entry->user_id] = true;
            }
        }

        if ($ids) {
            cache_users(array_keys($ids));
        }
    }

    /**
     * The projects running in [from, to), in the viewer's scope and
     * only when their Projects layer is on, read unprimed: the strip
     * needs only each one's first and last day.
     *
     * @return CalendarEntry[]
     */
    private static function weekProjects(string $from, string $to): array
    {
        $viewer = get_current_user_id();
        $layers = CalendarService::prefs($viewer)['layers'];

        if (!in_array(CalendarEntry::KIND_PROJECT, CalendarService::kindsFor($viewer, $layers), true)) {
            return [];
        }

        return CalendarService::window($from, $to, [
            'kinds' => [CalendarEntry::KIND_PROJECT],
            'limit' => CalendarService::CAP_WEEK,
            'prime' => false,
        ])['entries'];
    }

    /** The day after $date (Y-m-d). */
    private static function nextDay(string $date): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
    }

    /** '1 visit', '3 visits'. */
    private static function plural(int $count, string $one, string $many): string
    {
        return $count . ' ' . ($count === 1 ? $one : $many);
    }
}
