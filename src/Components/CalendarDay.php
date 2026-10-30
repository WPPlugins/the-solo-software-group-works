<?php
// src/Components/CalendarDay.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\CalendarController;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;

/**
 * One day as a time grid, with lanes for whatever runs side by side.
 *
 * The grid's layout is PacksTimeLanes', which the Week view's columns
 * share: positions as CSS custom properties, overlapping items in
 * lanes (three here) and a "+N" chip past them, 7 AM to 7 PM
 * stretched to fit, and the now line on today.
 *
 * Below 783px the day is the agenda (Part 7). The stylesheet lays
 * the grid's markup out as a list: items static and in time order,
 * every one of them (the ones a chip stands for included), with
 * their own time column in place of the rail, and Anytime after
 * them. Past CalendarAgenda::FOLD_AFTER timed items the day folds
 * into the agenda's hour groups instead, built here from the rows
 * already read, and the flat list stays a desktop grid only. Either
 * way the phone costs no second query.
 *
 * By servicer (a manager on Everyone, so only with the Team
 * feature, which the scope pill rides) is a list, not a grid, and is
 * the agenda's job: the view hands a one-day agenda the grouping and
 * this class skips its own query.
 *
 * The head carries the add menu's '+' (addDate) on today or a later
 * day, when the viewer may add anything.
 *
 * Usage:
 *   <x-tssg.calendar-day :date="$date" :group="$group" />
 */
class CalendarDay extends Component
{
    use PacksTimeLanes;

    /** Item lanes a cluster draws side by side; more go to its chip. */
    public const MAX_LANES = 3;

    /**
     * Ongoing rows the desktop shows above the grid; the rest fold
     * into "+N ongoing". A phone lists every one (Part 7).
     */
    public const ONGOING_SHOWN = 3;

    public string $date;
    public bool   $canGroup;
    public bool   $grouped;

    public string $label      = '';
    public string $countLabel = '';
    public bool   $isToday    = false;

    /** Nothing on the day: the view draws the shared empty row. */
    public bool $isEmpty = false;

    /** The day the head's '+' adds to, or '' when there is no '+'. */
    public string $addDate = '';

    /** @var CalendarEntry[] */
    public array $ongoing = [];

    /**
     * The ongoing rows, each marked when the desktop folds it: past
     * ONGOING_SHOWN a row is hidden from 783px up and listed again in
     * the "+N ongoing" fold ($ongoingFolded), so a business with a
     * handful of running projects still sees the hour grid on its
     * first screen. Below 783px the same rows are the agenda's pinned
     * Ongoing lines, every one shown.
     *
     * @var list<array{entry: CalendarEntry, folded: bool}>
     */
    public array $ongoingRows = [];

    /** @var CalendarEntry[] */
    public array $ongoingFolded = [];
    public string $ongoingMoreLabel = '';

    /** @var CalendarEntry[] */
    public array $anytime = [];
    public string $anytimeLabel = '';

    /**
     * Anytime opens only while it is short (CalendarAgenda::FOLD_AFTER
     * items); a longer one stays closed as "Anytime (n)", so a day of
     * tasks never pushes the hour grid below the fold.
     */
    public bool $anytimeOpen = true;

    /**
     * Timed items in time order, each with its inline position and,
     * when a chip stands in for it on the grid, that chip's index
     * (else null).
     *
     * @var list<array{entry: CalendarEntry, style: string, chip: ?int}>
     */
    public array $items = [];

    /**
     * The "+N" chips. Each ships only its label: its list is filled on
     * first open from copies of the grid items it stands for (those
     * whose chip is its index), so a dense day sends each row once to
     * the grid rather than again inside the chip.
     *
     * @var list<array{index: int, label: string, ariaLabel: string, style: string}>
     */
    public array $chips = [];

    /**
     * A dense day's timed rows by the hour, for the phone; empty
     * when the day lists them flat.
     *
     * @var list<array{label: string, entries: CalendarEntry[]}>
     */
    public array $folds = [];

    /** The now line's position, or '' when it is not drawn. */
    public string $nowStyle = '';

    public string $truncatedNote = '';

    /** An empty day's note when layers are off (CalendarAgenda's). */
    public string $hiddenNote = '';

    /** Visits hidden by a lapsed license (CalendarAgenda's). */
    public bool $visitsLocked = false;

    public function __construct(string $date, string $group = 'time')
    {
        $viewerId = get_current_user_id();
        $prefs    = CalendarService::prefs($viewerId);

        $this->date     = $date;
        // By servicer needs Everyone on the scope pill, so the
        // Team feature: CalendarAgenda's rule.
        $this->canGroup = CalendarService::hasScopeChoice($viewerId)
            && Access::canViewAllSchedules($viewerId)
            && $prefs['scope'] === CalendarService::SCOPE_ALL;
        $this->grouped  = $this->canGroup && $group === CalendarAgenda::GROUP_SERVICER;

        // The grouped list is the agenda's to draw, from its own window.
        if ($this->grouped) {
            return;
        }

        $tomorrow = self::utc($date)->modify('+1 day')->format('Y-m-d');
        // Timed first, so a day past CAP_DAY drops its later untimed
        // rows rather than the hour grid (Part 7). partitionDay()
        // sorts the timed rows itself.
        $window   = CalendarService::window($date, $tomorrow, [
            'limit'      => CalendarService::CAP_DAY,
            'timedFirst' => true,
        ]);
        $parts    = CalendarService::partitionDay($window['entries'], $date);

        $count = count($parts['ongoing']) + count($parts['anytime']) + count($parts['timed']);

        $this->label        = wp_date('D M j', self::utc($date)->getTimestamp(), new \DateTimeZone('UTC'));
        $this->isToday      = $date === CalendarService::today();
        $this->isEmpty      = $count === 0;
        $this->countLabel   = $count === 0 ? '' : ($count === 1 ? '1 item' : $count . ' items');
        $this->hiddenNote   = $count === 0 ? CalendarService::hiddenNote($viewerId) : '';
        $this->visitsLocked = CalendarService::visitsLocked();
        $this->ongoing      = $parts['ongoing'];
        $this->foldOngoing($parts['ongoing']);
        $this->anytime      = $parts['anytime'];
        $this->anytimeLabel = 'Anytime (' . count($parts['anytime']) . ')';
        $this->anytimeOpen  = count($parts['anytime']) <= CalendarAgenda::FOLD_AFTER;

        if ($date >= CalendarService::today() && CalendarController::addOptions($viewerId)['any']) {
            $this->addDate = $date;
        }

        $timed = self::byStartThenEnd($parts['timed']);

        $this->sizeGrid($timed);
        [$this->items, $this->chips] = $this->laneDay($timed, self::MAX_LANES);
        $this->drawRail();
        $this->nowStyle = $this->nowStyleFor($date);

        if (count($parts['timed']) > CalendarAgenda::FOLD_AFTER) {
            $this->folds = CalendarAgenda::byHour($parts['timed']);
        }

        if ($window['truncated']) {
            $more = (int) $window['total'] - count($window['entries']);

            $this->truncatedNote = CalendarAgenda::capNoteFor($more, $viewerId);
        }
    }

    public function render(): string
    {
        return 'admin.components.calendar-day';
    }

    /**
     * Mark the ongoing rows past ONGOING_SHOWN for the desktop's fold.
     *
     * @param CalendarEntry[] $ongoing
     */
    private function foldOngoing(array $ongoing): void
    {
        foreach (array_values($ongoing) as $i => $entry) {
            $folded = $i >= self::ONGOING_SHOWN;

            $this->ongoingRows[] = ['entry' => $entry, 'folded' => $folded];

            if ($folded) {
                $this->ongoingFolded[] = $entry;
            }
        }

        if ($this->ongoingFolded !== []) {
            $this->ongoingMoreLabel = '+' . count($this->ongoingFolded) . ' ongoing';
        }
    }

    private static function utc(string $day): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));

        return $date ?: new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
    }
}
