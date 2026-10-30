<?php
// src/Components/CalendarEntryRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Crm\Model\ServiceVisit;

/**
 * One item on the calendar, drawn as the button that opens its detail.
 *
 * Three variants share the class, so a visit reads the same wherever
 * it turns up:
 *
 *   row      The agenda and day lists. A time column, the title in
 *            bold over a meta line (client, servicer, span), and a
 *            badge on the right. About 48px tall, a comfortable tap.
 *   compact  The dashboard widget. One line:
 *            "9:00–10:30 AM · Lawn care · Smith · AK · Log".
 *   ongoing  The pinned line for a span that began on an earlier day:
 *            "Deck rebuild · Day 4 of 10 · ends Oct 18 · Alex Kim". A
 *            ten-day job costs each day one line, never the full
 *            card again. A phone gets the short span, "Day 4/10",
 *            which keeps its room while the title gives way, and the
 *            name is left off a line that is the viewer's own on
 *            their own schedule (a Servicer's every line).
 *
 * Every value comes from the entry's display(), which the window
 * primed in a handful of queries, so a row runs none of its own. The
 * one thing worked out here is a project's day count: a project is a
 * single row across its whole span, and only the caller knows which
 * day is being drawn, so it passes $day.
 *
 * The kind sets the dot in the first column. A double booking adds a
 * quiet grey "Overlaps" tag beside the badge, a meeting still waiting
 * on the client draws its dot as a ring, and a skipped visit drops to
 * low contrast with "Skipped" in the badge.
 *
 * Usage:
 *   <x-tssg.calendar-entry-row :entry="$entry" />
 *   <x-tssg.calendar-entry-row :entry="$entry" variant="ongoing" :day="$date" />
 */
class CalendarEntryRow extends Component
{
    public const VARIANTS = ['row', 'compact', 'ongoing'];

    public int    $entryId;
    public string $variant;
    public string $title;

    /** Top of the time column: '9:00 AM', 'All day', 'Anytime'. */
    public string $timeText;

    /** Bottom of the time column, the end time; '' for an untimed item. */
    public string $timeEnd;

    /** Client, servicer and span, joined; '' when there is none. */
    public string $meta;

    /** The span part of an ongoing line: 'Day 4 of 10 · ends Oct 18'. */
    public string $spanText;

    /** The same on a phone: 'Day 4/10'. */
    public string $spanShort;

    public string $assignee;
    public string $badge;
    public string $badgeTone;

    /** The servicer is booked on something else at the same time. */
    public bool   $overlaps;
    public string $classes;
    public string $ariaLabel;

    public function __construct(CalendarEntry $entry, string $variant = 'row', string $day = '')
    {
        $display = $entry->display();

        $this->variant = in_array($variant, self::VARIANTS, true) ? $variant : 'row';
        $this->entryId = (int) $display['id'];
        $this->title   = (string) $display['title'];

        [$this->timeText, $this->timeEnd] = $this->timeColumn($display);

        [$this->spanText, $this->spanShort] = $this->spanTexts($display, $day);
        $this->assignee = $this->variant === 'compact'
            ? (string) $display['assigneeInitials']
            : self::servicer($display);

        if ($this->variant === 'ongoing' && self::isOwnLine($entry)) {
            $this->assignee = '';
        }

        $this->meta = $this->metaLine($display);

        [$this->badge, $this->badgeTone] = $this->badgeFor($display);
        $this->overlaps = (bool) $display['overlaps'];

        $this->classes   = $this->classList($display);
        $this->ariaLabel = $this->describe($display);
    }

    /**
     * The compact line after its time: title and client. The
     * initials follow in their own span, outside the part that is
     * cut short on a narrow screen, since who is on it is what a
     * manager dispatching from a phone reads the line for.
     */
    public function compactLine(): string
    {
        return self::join([$this->title, $this->meta]);
    }

    public function render(): string
    {
        return 'admin.components.calendar-entry-row';
    }

    /**
     * Start over end for a timed item. An untimed one says what
     * display() calls it: 'All day', or 'Anytime' for a visit or
     * meeting with no time. The compact variant has room for one line only, so it
     * takes the whole range ('9:00–10:30 AM') on top.
     *
     * @return array{0: string, 1: string}
     */
    private function timeColumn(array $display): array
    {
        if ($display['allDay']) {
            return [(string) $display['timeLabel'], ''];
        }

        if ($this->variant === 'compact') {
            return [(string) $display['timeLabel'], ''];
        }

        $start = (int) $display['startMinutes'];
        $end   = (int) $display['endMinutes'];

        return [
            (string) $display['startLabel'],
            $end > $start ? self::clock($end) : '',
        ];
    }

    /**
     * How far through its span the item is on $day, in full and in
     * the phone's short form.
     *
     * A visit carries one row per day, so its own spanLabel already
     * says 'Day 4 of 10 · ends Oct 18'. A project keeps one row for the
     * whole span; its spanLabel is 'Through Oct 30', and the day count
     * is counted here from firstDay and lastDay. Without a day, the
     * project falls back to its own label.
     *
     * @return array{0: string, 1: string}
     */
    private function spanTexts(array $display, string $day): array
    {
        $label = (string) $display['spanLabel'];
        $short = $display['multiDay'] && (int) $display['spanDays'] > 1
            ? sprintf('Day %d/%d', (int) $display['spanDay'], (int) $display['spanDays'])
            : $label;

        if ($display['kind'] !== CalendarEntry::KIND_PROJECT || $day === '') {
            return [$label, $short];
        }

        $first = self::date((string) $display['firstDay']);
        $last  = self::date((string) $display['lastDay']);
        $on    = self::date($day);

        if (!$first || !$last || !$on || $last < $first) {
            return [$label, $label];
        }

        $total = (int) $first->diff($last)->days + 1;
        $count = max(1, min($total, (int) $first->diff($on)->format('%r%a') + 1));

        return [
            sprintf('Day %d of %d', $count, $total)
                . ' · ends ' . wp_date('M j', $last->getTimestamp(), $last->getTimezone()),
            sprintf('Day %d/%d', $count, $total),
        ];
    }

    /**
     * Whether an ongoing line is the viewer's own on their own
     * schedule (the Mine scope, a Servicer's only one), where naming
     * them says nothing and costs the title its room. Anywhere else,
     * Everyone included, the name stays.
     */
    private static function isOwnLine(CalendarEntry $entry): bool
    {
        $viewer = get_current_user_id();

        return $viewer > 0
            && (int) $entry->user_id === $viewer
            && CalendarService::prefs($viewer)['scope'] === CalendarService::SCOPE_MINE;
    }

    /**
     * The second line of a row, or the tail of the compact line.
     * The row names the servicer in full; the compact line's
     * initials are drawn apart from it. The ongoing line is built in
     * the view from its own parts, so it takes nothing here.
     */
    private function metaLine(array $display): string
    {
        return match ($this->variant) {
            'compact' => (string) $display['client'],
            'ongoing' => '',
            default   => self::join([
                (string) $display['client'],
                self::servicer($display),
                (string) $display['spanLabel'],
            ]),
        };
    }

    /**
     * The badge on the right and its tone.
     *
     * A skipped visit names its status, so a muted row still says why.
     * Otherwise a visit's log state comes first (Log, Log open, Logged),
     * and any other item shows its status only when the status is the
     * news: done, or a meeting the client has not answered. A row that
     * is simply scheduled carries no badge, so a busy day is not a
     * column of "Scheduled".
     *
     * @return array{0: string, 1: string}
     */
    private function badgeFor(array $display): array
    {
        if ($display['muted']) {
            return [(string) $display['statusLabel'], 'muted'];
        }

        if ($display['logLabel'] !== '') {
            $tone = match ($display['logState']) {
                ServiceVisit::LOG_DONE => 'done',
                ServiceVisit::LOG_OPEN => 'open',
                default                => 'log',
            };

            return [(string) $display['logLabel'], $tone];
        }

        if ($display['done']) {
            return [(string) $display['statusLabel'], 'done'];
        }

        if ($display['tentative']) {
            return [(string) $display['statusLabel'], 'tentative'];
        }

        return ['', ''];
    }

    private function classList(array $display): string
    {
        $classes = [
            'tssg-calendar-row',
            'tssg-calendar-row--' . $this->variant,
            'tssg-calendar-row--' . sanitize_html_class((string) $display['kind']),
        ];

        $states = [
            'is-muted'     => $display['muted'],
            'is-done'      => $display['done'],
            'is-tentative' => $display['tentative'],
            'is-overlap'   => $display['overlaps'],
        ];

        foreach ($states as $class => $on) {
            if ($on) {
                $classes[] = $class;
            }
        }

        return implode(' ', $classes);
    }

    /**
     * What a screen reader hears: kind and title, then when, who and
     * where it stands, e.g. "Visit: Lawn care for Smith, Jo. 9:00–10:30
     * AM. Alex Kim. Log. Overlaps another booking."
     */
    private function describe(array $display): string
    {
        $when = $this->variant === 'ongoing'
            ? 'Ongoing, ' . str_replace(' · ', ', ', $this->spanText)
            : (string) $display['dateLabel'] . ', ' . $display['timeLabel'];

        $parts = [
            $display['kindLabel'] . ': ' . self::join([$this->title, (string) $display['client']], ' for '),
            $when,
            self::servicer($display),
            $this->badge !== '' ? $this->badge : (string) $display['statusLabel'],
        ];

        if ($display['overlaps']) {
            $parts[] = 'Overlaps another booking';
        }

        return self::join($parts, '. ') . '.';
    }

    /**
     * Who holds the row, by name. A visit nobody holds reads
     * "Unassigned": only a manager or the service's lead ever sees
     * one, and to them that is the point of the line.
     */
    private static function servicer(array $display): string
    {
        if ($display['kind'] === CalendarEntry::KIND_VISIT && (int) $display['assigneeId'] <= 0) {
            return 'Unassigned';
        }

        return (string) $display['assigneeName'];
    }

    /** Minutes after midnight as '10:30 AM'; 1440 reads as midnight. */
    private static function clock(int $minutes): string
    {
        return gmdate('g:i A', ($minutes % 1440) * 60);
    }

    private static function date(string $ymd): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new \DateTimeZone('UTC'));

        return $date ?: null;
    }

    /** Non-empty parts joined with a middle dot (or $glue). */
    private static function join(array $parts, string $glue = ' · '): string
    {
        return implode($glue, array_filter(
            array_map('trim', $parts),
            static fn (string $part) => $part !== ''
        ));
    }
}
