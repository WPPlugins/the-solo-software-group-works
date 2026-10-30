<?php
// src/Components/CalendarWeekStrip.php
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
 * A week as seven day pills, each with its weekday, its date and a
 * dot per item: the dashboard widget's strip, and the Week view's on
 * a phone.
 *
 * Each pill carries data-calendar-day, and calendar.js loads that
 * day under the strip through the range route; the strip itself
 * only draws what it is given. In the widget a pill is a button. In
 * the Week view ($links) it is a link to that day of the same week,
 * so the strip works with no script. The caller works out the days
 * (daysFor()) from what it already read, so the strip runs no query
 * of its own.
 *
 * Dots stop at three; a busier day shows three and a small plus, so
 * a glance tells a light day from a full one without anyone
 * counting. The count itself is in each pill's label for a screen
 * reader.
 *
 * Days array shape, seven entries in order:
 *   [
 *     'date'       => '2026-10-12',
 *     'weekday'    => 'Mon',
 *     'dayNumber'  => '12',
 *     'count'      => 3,
 *     'isToday'    => true,
 *     'isSelected' => true,
 *     'label'      => 'Mon Oct 12, 3 items',
 *     'url'        => '' (or the day's page link, with $links)
 *   ]
 *
 * Usage:
 *   <x-tssg.calendar-week-strip :days="$weekDays" />
 *   <x-tssg.calendar-week-strip :days="$weekDays" :links="true" label="Pick a day" />
 */
class CalendarWeekStrip extends Component
{
    /** Dots drawn before a day reads as "more than three". */
    public const MAX_DOTS = 3;

    public array  $days;
    public bool   $links;
    public string $label;

    public function __construct(array $days, bool $links = false, string $label = 'This week')
    {
        $this->days  = array_values(array_filter($days, 'is_array'));
        $this->links = $links;
        $this->label = $label;
    }

    /**
     * The seven days from the week's first, $selected picked. The
     * dots are CalendarService::dayCounts(), counted in the database,
     * so a week past a window's cap still shows every day. Projects
     * stay out of the dots, as dayCounts() leaves them: a month-long
     * project would put a dot under every day and say nothing. The
     * pill's label does count the projects running that day, from
     * the project rows in hand, so it agrees with the day's own list.
     * With $links each day carries its page link
     * (CalendarController::dayUrl()), for the Week view's strip.
     *
     * @param array<string, int> $counts  Y-m-d => rows, projects aside
     * @param CalendarEntry[]    $entries rows holding the week's projects
     */
    public static function daysFor(
        string $from,
        string $selected,
        array $counts,
        array $entries,
        bool $links = false
    ): array {
        $utc      = new DateTimeZone('UTC');
        $first    = new DateTimeImmutable($from, $utc);
        $last     = $first->modify('+6 days')->format('Y-m-d');
        $today    = CalendarService::today();
        $projects = [];

        foreach ($entries as $entry) {
            if ((string) $entry->kind !== CalendarEntry::KIND_PROJECT) {
                continue;
            }

            $shown = $entry->display();
            $day   = max((string) $shown['firstDay'], $from);
            $end   = min((string) $shown['lastDay'], $last);

            while ($day <= $end) {
                $projects[$day] = ($projects[$day] ?? 0) + 1;
                $day = (new DateTimeImmutable($day, $utc))->modify('+1 day')->format('Y-m-d');
            }
        }

        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $date  = $first->modify('+' . $i . ' days')->format('Y-m-d');
            $count = $counts[$date] ?? 0;
            $total = $count + ($projects[$date] ?? 0);

            $days[] = [
                'date'       => $date,
                'weekday'    => FormatUtils::date($date, 'D'),
                'dayNumber'  => FormatUtils::date($date, 'j'),
                'count'      => $count,
                'isToday'    => $date === $today,
                'isSelected' => $date === $selected,
                'label'      => FormatUtils::date($date, 'D M j') . ', '
                    . ($total === 0 ? 'no items' : ($total === 1 ? '1 item' : $total . ' items')),
                'url'        => $links ? CalendarController::dayUrl($date) : '',
            ];
        }

        return $days;
    }

    /**
     * The marks under a day's number: one 'dot' per item up to
     * three, then a 'plus' for a busier day. The view prints one
     * span per mark and leaves their look to CSS. Static, so the
     * month's cells mark their days the same way.
     *
     * @return string[]
     */
    public static function dots(int $count): array
    {
        $marks = array_fill(0, min(max(0, $count), self::MAX_DOTS), 'dot');

        if ($count > self::MAX_DOTS) {
            $marks[] = 'plus';
        }

        return $marks;
    }

    /**
     * The state classes a pill carries after its base class, with
     * the leading space: ' is-today is-selected', or ''.
     */
    public function modifiers(array $day): string
    {
        $classes = '';

        if (!empty($day['isToday'])) {
            $classes .= ' is-today';
        }

        if (!empty($day['isSelected'])) {
            $classes .= ' is-selected';
        }

        return $classes;
    }

    /**
     * aria-current for a pill link: today is the date, the picked day
     * the current one; '' for neither.
     */
    public function current(array $day): string
    {
        if (!empty($day['isToday'])) {
            return 'date';
        }

        return !empty($day['isSelected']) ? 'true' : '';
    }

    /** aria-pressed for a pill: the selected day is the pressed one. */
    public function pressed(array $day): string
    {
        return !empty($day['isSelected']) ? 'true' : 'false';
    }

    public function render(): string
    {
        return 'admin.components.calendar-week-strip';
    }
}
