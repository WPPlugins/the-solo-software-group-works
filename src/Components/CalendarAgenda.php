<?php
// src/Components/CalendarAgenda.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\CalendarController;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;

/**
 * The agenda: days in order, each a short list of what is on it.
 *
 * The phone's default view, the month's day panel (one day) and the
 * Day view's By servicer list all draw through here. Self-resolving
 * for the signed-in viewer, like the dashboard widgets: one window
 * query for the whole range, primed in a handful more, then
 * CalendarService::partitionDay() sorts each day into its three
 * groups. Nothing here queries per row.
 *
 * Each day reads top to bottom, as the dashboard widget does:
 *
 *   Ongoing   one pinned line per span that began earlier
 *   Timed     in start order; past eight they fold into native
 *             <details> hour groups ("9 AM · 3"), so a dense day
 *             stays a short page with no script involved
 *   Anytime   untimed items last, under their own "Anytime (n)",
 *             so the heading never reads as the timed rows' own
 *
 * A manager looking at Everyone on the scope pill (which takes the
 * Team feature: without it a manager's 'all' is a schedule of one)
 * can switch to By servicer, which lists each person's day under
 * their name, Unassigned last, in the same order (their ongoing
 * spans, then timed, then anytime), so no row sits outside a
 * group; a posted group is ignored otherwise.
 * A run
 * of empty days collapses into one section headed by its range
 * ("Wed Oct 14 – Sun Oct 18") rather than a stack of empty headings.
 * Today always keeps its own. An empty section draws the shared
 * empty row (.tssg-calendar-empty) where a busy day draws its cards,
 * so the two read as one design.
 *
 * A viewer who may add anything gets a '+' on each day from today
 * on (addDate), which opens the page's add menu for that day. A run
 * of empty days carries one '+' in its heading, for its first day,
 * which is never past when the run is ahead.
 *
 * Past the cap the range stops at the last whole day, says how many
 * more there are, and the Next button picks up from the cut day, so
 * no day is ever drawn half full.
 *
 * With append on, only the day sections and the Next button come
 * back: calendar.js swaps them in for the Next button it replaces.
 * With groupable off there is no By time / By servicer pair: the
 * Week view's phone panel, whose week carries its own.
 *
 * Usage:
 *   <x-tssg.calendar-agenda :date="$date" />
 *   <x-tssg.calendar-agenda :date="$date" :days="1" />
 *   <x-tssg.calendar-agenda :date="$date" :days="14" :group="$group" :append="true" />
 */
class CalendarAgenda extends Component
{
    /** Timed rows a day lists before it folds them into hour groups. */
    public const FOLD_AFTER = 8;

    public const GROUP_TIME     = 'time';
    public const GROUP_SERVICER = 'servicer';

    public string $date;
    public int    $days;
    public bool   $append;

    /** Whether the By time / By servicer pair is offered. */
    public bool $canGroup;

    /** Whether the By servicer grouping is in effect. */
    public bool $grouped;

    /** Whether the viewer may add anything to a day ('+'). */
    public bool $canAdd;

    /**
     * What the view draws, in order: day sections, a run of empty
     * days being one section of its own.
     *
     * @var list<array<string,mixed>>
     */
    public array $blocks = [];

    /** '+12 more, filter by servicer' past the cap, else ''. */
    public string $truncatedNote = '';

    /**
     * When the range drew nothing and layers are off: 'Visits are
     * hidden. Turn them on under Show.' Else ''.
     */
    public string $hiddenNote = '';

    /**
     * A viewer below core (a Servicer) on a lapsed license: their
     * visits are hidden, and their schedule is mostly visits, so the
     * view says why rather than reading as an empty schedule. Never
     * on an appended page, which the first page already explained.
     */
    public bool $visitsLocked = false;

    /** Where the Next button starts; '' when there is no button. */
    public string $nextDate = '';
    public string $nextLabel;

    public function __construct(
        string $date,
        int $days = 14,
        string $group = 'time',
        bool $append = false,
        bool $groupable = true
    ) {
        $viewerId = get_current_user_id();

        $this->date      = $date;
        $this->days      = max(1, $days);
        $this->append    = $append;
        $this->nextLabel = 'Next ' . CalendarService::AGENDA_DAYS . ' days';

        // A lone day (the month's panel, By servicer) is read timed
        // first, so past CAP_DAY its later untimed rows go rather
        // than its timed schedule. The 14-day agenda keeps start
        // order: cutAtLastWholeDay() depends on it.
        $window = CalendarService::window($date, self::addDays($date, $this->days), [
            'limit'      => $this->days === 1 ? CalendarService::CAP_DAY : CalendarService::CAP_AGENDA,
            'timedFirst' => $this->days === 1,
        ]);

        $this->canGroup = $groupable
            && CalendarService::hasScopeChoice($viewerId)
            && Access::canViewAllSchedules($viewerId)
            && $window['scope'] === CalendarService::SCOPE_ALL;
        $this->grouped  = $this->canGroup && $group === self::GROUP_SERVICER;
        $this->canAdd   = CalendarController::addOptions($viewerId)['any'];

        $drawDays = $this->days;
        $next     = self::addDays($date, $this->days);

        if ($window['truncated'] && $this->days > 1) {
            [$drawDays, $next] = $this->cutAtLastWholeDay($window['entries']);
        }

        $shown = $this->buildBlocks($window['entries'], $drawDays);

        if ($shown === 0 && !$append) {
            $this->hiddenNote = CalendarService::hiddenNote($viewerId);
        }

        $this->visitsLocked = !$append && CalendarService::visitsLocked();

        if ($window['truncated']) {
            $this->truncatedNote = self::capNoteFor((int) $window['total'] - $shown, $viewerId);
        }

        if ($this->days === CalendarService::AGENDA_DAYS) {
            $this->nextDate = $next;
        }
    }

    public function render(): string
    {
        return 'admin.components.calendar-agenda';
    }

    /**
     * Walk the range a day at a time, folding empty days into runs.
     * Returns how many distinct items were drawn, for the "+N more"
     * line.
     *
     * @param CalendarEntry[] $entries
     */
    private function buildBlocks(array $entries, int $drawDays): int
    {
        $today = CalendarService::today();
        $shown = [];
        $gap   = [];

        for ($i = 0; $i < $drawDays; $i++) {
            $day   = self::addDays($this->date, $i);
            $parts = CalendarService::partitionDay($entries, $day);
            $count = count($parts['ongoing']) + count($parts['anytime']) + count($parts['timed']);

            // A lone day (the month's panel) and today always keep
            // their heading; any other empty day joins the run.
            if ($count === 0 && $this->days > 1 && $day !== $today) {
                $gap[] = $day;
                continue;
            }

            $this->flushGap($gap);
            $this->blocks[] = $this->dayBlock($day, $parts, $count, $day === $today);

            foreach ($parts as $group) {
                foreach ($group as $entry) {
                    $shown[$entry->display()['id']] = true;
                }
            }
        }

        $this->flushGap($gap);

        return count($shown);
    }

    /**
     * One day's section. Exactly one of timed, hours and servicers is
     * filled, so the view draws whichever is not empty. By servicer
     * leaves the day's own ongoing and anytime lists empty too: each
     * person's group carries its own.
     *
     * @param array{ongoing: CalendarEntry[], anytime: CalendarEntry[], timed: CalendarEntry[]} $parts
     */
    private function dayBlock(string $day, array $parts, int $count, bool $isToday): array
    {
        $block = [
            'date'         => $day,
            'label'        => self::dayLabel($day),
            'isToday'      => $isToday,
            'isEmpty'      => $count === 0,
            'addDate'      => $this->canAdd && $day >= CalendarService::today() ? $day : '',
            'addLabel'     => self::dayLabel($day),
            'countLabel'   => $count === 0 ? '' : self::itemCount($count),
            'ongoing'      => $parts['ongoing'],
            'anytime'      => [],
            'anytimeLabel' => 'Anytime (' . count($parts['anytime']) . ')',
            'timed'        => [],
            'hours'        => [],
            'servicers'    => [],
        ];

        // By servicer, every row of the day goes under its person,
        // spans included: someone whose only work is the third day
        // of a long visit still gets a group, and a group's count
        // and red edges take in the span they are on all day.
        if ($this->grouped) {
            $block['ongoing']   = [];
            $block['servicers'] = self::byServicer($parts);

            return $block;
        }

        $block['anytime'] = $parts['anytime'];

        if (count($parts['timed']) > self::FOLD_AFTER) {
            $block['hours'] = self::byHour($parts['timed']);
        } else {
            $block['timed'] = $parts['timed'];
        }

        return $block;
    }

    /**
     * Turn a run of empty days into one section headed by its range.
     * Today is never in a run, so a run is wholly past, and has no
     * '+', or wholly ahead, and its '+' adds to the run's first day.
     */
    private function flushGap(array &$gap): void
    {
        if ($gap === []) {
            return;
        }

        $first = $gap[0];
        $last  = $gap[count($gap) - 1];

        $label = $first === $last
            ? self::dayLabel($first)
            : self::dayLabel($first) . ' – ' . self::dayLabel($last);

        $addDate = $this->canAdd && $first >= CalendarService::today() ? $first : '';

        $this->blocks[] = [
            'date'         => $first,
            'label'        => $label,
            'isToday'      => false,
            'isEmpty'      => true,
            'addDate'      => $addDate,
            'addLabel'     => self::dayLabel($first),
            'countLabel'   => '',
            'ongoing'      => [],
            'anytime'      => [],
            'anytimeLabel' => '',
            'timed'        => [],
            'hours'        => [],
            'servicers'    => [],
        ];

        $gap = [];
    }

    /**
     * Past the cap, the window holds the earliest rows and the day
     * they ran out on is only partly there. Draw up to the day before
     * it and start the next load on it. A first day that alone fills
     * the cap is drawn as far as it goes.
     *
     * @param CalendarEntry[] $entries
     * @return array{0: int, 1: string}
     */
    private function cutAtLastWholeDay(array $entries): array
    {
        $last = '';
        foreach ($entries as $entry) {
            $display = $entry->display();
            if ($display['kind'] !== CalendarEntry::KIND_PROJECT && $display['date'] > $last) {
                $last = $display['date'];
            }
        }

        $whole = $last === '' ? 0 : self::daysBetween($this->date, $last);

        if ($whole < 1) {
            return [1, self::addDays($this->date, 1)];
        }

        return [min($whole, $this->days), $last];
    }

    /**
     * The cap note, shared with CalendarDay. Where a scope pill
     * exists, narrowing the scope is the way to see the rest, so the
     * note says how in the pill's own terms: a manager's lists the
     * servicers, a CRM User's offers Mine and My services.
     */
    public static function capNoteFor(int $more, int $viewerId): string
    {
        if ($more < 1) {
            return '';
        }

        $hint = '';
        if (CalendarService::hasScopeChoice($viewerId)) {
            $hint = Access::canViewAllSchedules($viewerId)
                ? ', filter by servicer'
                : ', switch to Mine or My services';
        }

        return '+' . $more . ' more' . $hint;
    }

    /**
     * A day's rows under each servicer's name, by name, Unassigned
     * last. A row goes to the person who holds it (a project to its
     * lead, a span with no assignee to Unassigned), and each group
     * keeps the day's order: its ongoing spans, then its timed rows
     * in start order, then its untimed ones.
     *
     * @param array{ongoing: CalendarEntry[], anytime: CalendarEntry[], timed: CalendarEntry[]} $parts
     * @return list<array{name: string, countLabel: string, ongoing: CalendarEntry[], timed: CalendarEntry[], anytime: CalendarEntry[], anytimeLabel: string}>
     */
    private static function byServicer(array $parts): array
    {
        $groups = [];

        foreach (['ongoing', 'timed', 'anytime'] as $list) {
            foreach ($parts[$list] as $entry) {
                $display = $entry->display();
                $id      = (int) $display['assigneeId'];

                $groups[$id] ??= [
                    'name'    => $id > 0 && $display['assigneeName'] !== '' ? $display['assigneeName'] : 'Unassigned',
                    'ongoing' => [],
                    'timed'   => [],
                    'anytime' => [],
                ];
                $groups[$id][$list][] = $entry;
            }
        }

        uksort($groups, static function (int $a, int $b) use ($groups): int {
            if (($a === 0) !== ($b === 0)) {
                return $a === 0 ? 1 : -1;
            }

            return strnatcasecmp($groups[$a]['name'], $groups[$b]['name']);
        });

        $list = [];
        foreach ($groups as $group) {
            $group['countLabel'] = self::itemCount(
                count($group['ongoing']) + count($group['timed']) + count($group['anytime'])
            );
            // The untimed rows get their own small heading only when
            // timed ones sit above them, so it never reads as theirs.
            $group['anytimeLabel'] = $group['anytime'] !== [] && $group['timed'] !== []
                ? 'Anytime (' . count($group['anytime']) . ')'
                : '';
            $list[] = $group;
        }

        return $list;
    }

    /**
     * Timed rows folded by the hour they start in: '9 AM · 3'. The
     * Day view folds a dense day on a phone through here too, from
     * the rows it already read.
     *
     * @param CalendarEntry[] $timed already in start order
     * @return list<array{label: string, entries: CalendarEntry[]}>
     */
    public static function byHour(array $timed): array
    {
        $hours = [];

        foreach ($timed as $entry) {
            $hour = intdiv((int) $entry->display()['startMinutes'], 60);
            $hours[$hour][] = $entry;
        }

        $list = [];
        foreach ($hours as $hour => $entries) {
            $list[] = [
                'label'   => gmdate('g A', $hour * 3600) . ' · ' . count($entries),
                'entries' => $entries,
            ];
        }

        return $list;
    }

    private static function itemCount(int $count): string
    {
        return $count === 1 ? '1 item' : $count . ' items';
    }

    /** 'Mon Oct 12'. */
    private static function dayLabel(string $day): string
    {
        return wp_date('D M j', self::utc($day)->getTimestamp(), new \DateTimeZone('UTC'));
    }

    private static function addDays(string $day, int $days): string
    {
        return self::utc($day)->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    private static function daysBetween(string $from, string $to): int
    {
        return (int) self::utc($from)->diff(self::utc($to))->format('%r%a');
    }

    /**
     * A Y-m-d day as midnight UTC. Only the calendar date matters
     * here, and UTC has no daylight-saving gaps to step over.
     */
    private static function utc(string $day): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));

        return $date ?: new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
    }
}
