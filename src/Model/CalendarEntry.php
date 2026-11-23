<?php
// src/Model/CalendarEntry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\DescribesCalendarEntry;
use TSSG\Works\Crm\Repository\AddressRepository;
use TSSG\Works\Repository\CalendarEntryRepository;
use TSSG\Works\Service\IcsEvent;
use TSSG\Works\Service\IcsService;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceVisit;

/**
 * One day of something on the calendar.
 *
 * Rows are written only by CalendarReconciler, from what each
 * subject (a visit, a meeting, a task, a project) declares in
 * calendarEntries(). Nothing edits a row directly: moving a visit
 * saves the visit, and the save reconciles. editableFields() stays
 * at the default deny, so no autosave path can name a column here.
 *
 * A row holds only what the window query, the conflict check,
 * scoping and the feeds need: kind, status, the people, the client
 * and job ids, the times and the event identity. Labels, addresses,
 * log state and billed state are joined at read time and never
 * stored, so a renamed service or an edited address can never leave
 * a stale row behind.
 *
 * Identity: uid stays with the event for its whole life, through a
 * reschedule (a visit's uid is its chain's root), and sequence only
 * rises, so a subscribed calendar moves the event instead of showing
 * it twice. The reconciler owns both. toIcsEvent() carries them into
 * the personal feed and the .ics export, so those and the per-record
 * links (mainFor()) all name an event by the same uid.
 *
 * Display: what a row shows (its title, client, times, log state,
 * link) is worked out at read time, for a whole window at once, by
 * primeDisplay(), and read back per row through display().
 */
class CalendarEntry extends AbstractModel
{
    public const KIND_VISIT   = 'visit';
    public const KIND_MEETING = 'meeting';
    public const KIND_TASK    = 'task';
    public const KIND_PROJECT = 'project';

    /**
     * Statuses the "Skipped and completed" layer covers: a skipped
     * or completed visit, a completed task, a complete project.
     * With the layer off, the window query leaves them out.
     */
    public const INACTIVE_STATUSES = ['skipped', 'completed', 'complete'];

    /** entry_key of a subject's first (or only) day. */
    public const ENTRY_MAIN = 'main';

    /** A visit row's log badge, by ServiceVisit::logState(). */
    private const LOG_LABELS = [
        ServiceVisit::LOG_DONE      => 'Logged',
        ServiceVisit::LOG_OPEN      => 'Log open',
        ServiceVisit::LOG_AVAILABLE => 'Log',
    ];

    /**
     * What this row shows, set by primeDisplay() or worked out from
     * the row alone by display(). Declared, so AbstractModel's
     * magic __set never takes it for a column.
     */
    private array $display = [];

    /**
     * The fields a declared entry carries, in fingerprint order.
     * The subject, sequence, fingerprint and timestamps are the
     * reconciler's, not the declaration's.
     */
    public const FIELDS = [
        'entry_key', 'kind', 'status', 'user_id', 'lead_user_id',
        'client_id', 'job_id', 'starts_at', 'ends_at', 'all_day',
        'blocks_time', 'span_day', 'span_days', 'uid',
    ];

    /**
     * Every kind the calendar knows, kind => the row its app
     * declares in calendarKinds() (label, plural, feature, subject,
     * dates, span, capability, parentCascade, parentSetNull,
     * jobColumn, fallbackTitle, personLabel, statuses), built once.
     * The feature is checked at read time, so a build or license
     * without it keeps the rows and hides the layer.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function kinds(): array
    {
        static $kinds = null;

        return $kinds ??= Apps::merged('calendarKinds');
    }

    /** Key of day $day of a span: 'main' for the first, then 'd2' up. */
    public static function entryKey(int $day): string
    {
        return $day > 1 ? 'd' . $day : self::ENTRY_MAIN;
    }

    /**
     * Event identity for day $day of a subject, e.g.
     * visit-12@example.com, or visit-12-d2@example.com for the
     * second day of a span. A visit passes its chain's root id, so a
     * rescheduled visit keeps the uid the client already holds.
     */
    public static function uid(string $kind, int $id, int $day = 1): string
    {
        return "{$kind}-{$id}"
            . ($day > 1 ? "-d{$day}" : '')
            . '@' . IcsService::domain();
    }

    /**
     * Hash of a normalised entry, stored on the row so a reconcile
     * writes only the rows whose declaration moved. The entry has to
     * be normalised first (CalendarReconciler casts every field), or
     * an id read back as a string would hash differently.
     */
    public static function fingerprint(array $normalisedEntry): string
    {
        $fields = [];
        foreach (self::FIELDS as $field) {
            $fields[$field] = $normalisedEntry[$field] ?? null;
        }

        return md5((string) wp_json_encode($fields));
    }

    // -- Display

    /** The day this row sits on, Y-m-d: a project's first day. */
    public function day(): string
    {
        return substr((string) $this->starts_at, 0, 10);
    }

    /**
     * Work out what every row of a window shows, in the same few
     * queries however many rows there are (Part 10): one per kind
     * present for the subjects (projects and the visits' services
     * share the jobs table, so one read covers both), the visits'
     * live logs (ServiceVisit::primeRelations()), the clients
     * (AbstractClient::primeResolveCache()) and the people
     * (cache_users()). Nothing is read per row afterwards: no
     * service(), log() or find(). A week costs nine queries.
     *
     * $viewerId decides the links: null is the current user, 0 the
     * system, which gets none. $today is the day log states are
     * read against, so a whole window renders against one date.
     *
     * $places fills each row's location, for the feed's detail
     * opt-in, at the cost of two more queries when visits are
     * present: the visits' jobsite overrides and their services'
     * jobsites, one read per owner type. A visit's place is
     * ServiceVisit::effectiveJobsite()'s cascade worked out in
     * batch, never through AbstractJob::jobsiteAddress(), which
     * goes through address() and creates a missing row. A meeting's
     * place is its own location field, with no query. Without
     * $places every location stays ''.
     *
     * @param self[] $entries
     */
    public static function primeDisplay(
        array $entries,
        ?int $viewerId = null,
        ?string $today = null,
        bool $places = false
    ): void {
        $entries = array_values(array_filter(
            $entries,
            static fn($entry): bool => $entry instanceof self
        ));

        if ($entries === []) {
            return;
        }

        $viewer = $viewerId ?? get_current_user_id();
        $today  = $today ?? current_time('Y-m-d');

        $subjectIds = [];
        $clientIds  = [];
        $userIds    = [];

        foreach ($entries as $entry) {
            $subjectIds[(string) $entry->kind][] = (int) $entry->subject_id;
            $clientIds[] = (int) $entry->client_id;
            $userIds[]   = (int) $entry->user_id;
        }

        $subjects = [];
        $services = [];

        foreach (self::kinds() as $kind => $row) {
            $class = $row['subject'];
            $ids   = $subjectIds[$kind] ?? [];

            // Projects and the visits' services share the jobs table,
            // so they come back in the one query.
            if ($kind === self::KIND_PROJECT) {
                foreach ($subjects[self::KIND_VISIT] ?? [] as $visit) {
                    $ids[] = (int) $visit->service_id;
                }
            }

            if (empty($ids) || !class_exists($class)) {
                continue;
            }

            foreach ($class::repo()?->findByIds($ids) ?? [] as $subject) {
                if ($subject instanceof Service) {
                    $services[(int) $subject->id] = $subject;
                } elseif ($subject instanceof $class) {
                    $subjects[$kind][(int) $subject->id] = $subject;
                }
            }
        }

        $visitPlaces = [];

        if (!empty($subjects[self::KIND_VISIT])) {
            foreach ($subjects[self::KIND_VISIT] as $visit) {
                $visit->primeService($services[(int) $visit->service_id] ?? null);
            }

            // The services are in hand, so this reads only the logs.
            ServiceVisit::primeRelations(array_values($subjects[self::KIND_VISIT]));

            if ($places) {
                $visitPlaces = self::visitPlaces($subjects[self::KIND_VISIT], $services);
            }
        }

        AbstractClient::primeResolveCache($clientIds);

        $userIds = array_values(array_unique(array_filter($userIds)));
        if ($userIds !== []) {
            cache_users($userIds);
        }

        $links = self::linkAbilities($viewer);

        foreach ($entries as $entry) {
            $subject = $subjects[(string) $entry->kind][(int) $entry->subject_id] ?? null;

            $entry->display = array_merge(
                $entry->rowDisplay(),
                $entry->subjectDisplay($subject, $viewer, $today, $links),
                $places ? ['location' => self::placeOf($subject, $visitPlaces)] : []
            );
        }
    }

    /**
     * Each visit's jobsite as one line, keyed by visit id: its own
     * override when that carries a street, else its service's
     * jobsite when that does, else ''.
     *
     * @param ServiceVisit[]      $visits
     * @param array<int, Service> $services
     * @return array<int, string>
     */
    private static function visitPlaces(array $visits, array $services): array
    {
        $overrides = self::jobsitesByOwner(
            array_map(static fn(ServiceVisit $visit): int => (int) $visit->id, $visits),
            ServiceVisit::ADDRESS_OWNER_TYPE
        );

        // A service's addresses are owned as a job's.
        $jobsites = self::jobsitesByOwner(array_keys($services), AbstractJob::ADDRESS_OWNER_TYPE);

        $lines = [];

        foreach ($visits as $visit) {
            $override = $overrides[(int) $visit->id] ?? null;
            $jobsite  = $jobsites[(int) $visit->service_id] ?? null;

            if ($override && $override->hasStreet()) {
                $lines[(int) $visit->id] = $override->singleLine();
            } elseif ($jobsite && $jobsite->hasStreet()) {
                $lines[(int) $visit->id] = $jobsite->singleLine();
            } else {
                $lines[(int) $visit->id] = '';
            }
        }

        return $lines;
    }

    /**
     * The jobsite of each owner, keyed by owner id: the first of its
     * addresses holding the role, oldest first, as
     * AddressRepository::findByOwnerRole() picks it.
     *
     * @param int[] $ownerIds
     * @return array<int, Address>
     */
    private static function jobsitesByOwner(array $ownerIds, string $ownerType): array
    {
        $jobsites = [];

        foreach ((new AddressRepository())->forOwners($ownerIds, $ownerType) as $address) {
            $owner = (int) $address->owner_id;

            if (!isset($jobsites[$owner]) && $address->hasRole('jobsite')) {
                $jobsites[$owner] = $address;
            }
        }

        return $jobsites;
    }

    /**
     * Where a primed row happens: a visit's jobsite line, a
     * meeting's location field, nothing for a task or a project.
     *
     * @param array<int, string> $visitPlaces
     */
    private static function placeOf(?AbstractModel $subject, array $visitPlaces): string
    {
        if ($subject instanceof ServiceVisit) {
            return $visitPlaces[(int) $subject->id] ?? '';
        }

        if ($subject instanceof Meeting) {
            return trim((string) ($subject->location ?? ''));
        }

        return '';
    }

    /**
     * What this row shows. Every key is always present (see
     * rowDisplay()). A row primeDisplay() never reached is worked
     * out from its own columns: titled by its kind, with no client,
     * link or log state.
     */
    public function display(): array
    {
        if (!isset($this->display['id'])) {
            $this->display = array_merge($this->rowDisplay(), $this->display);
        }

        return $this->display;
    }

    /**
     * Set one display key, such as the overlap flag
     * CalendarService::markOverlaps() raises once a window is read.
     */
    public function setDisplay(string $key, mixed $value): void
    {
        $this->display[$key] = $value;
    }

    /**
     * Everything the row's own columns say, with the subject's
     * keys at their unprimed values.
     *
     * @return array<string, mixed>
     */
    private function rowDisplay(): array
    {
        $kind     = (string) $this->kind;
        $status   = (string) ($this->status ?? '');
        $day      = $this->day();
        $spanDay  = max(1, (int) $this->span_day);
        $spanDays = max($spanDay, (int) $this->span_days);

        [$firstDay, $lastDay]        = $this->spanBounds($kind, $day, $spanDay, $spanDays);
        [$startMinutes, $endMinutes] = $this->minutes();
        [$startLabel, $timeLabel]    = $this->timeLabels($kind);

        $multiDay = $spanDays > 1 || ($kind === self::KIND_PROJECT && $lastDay > $firstDay);

        $assigneeId   = (int) $this->user_id;
        $assigneeName = $assigneeId > 0 ? UserSettings::displayName($assigneeId) : '';

        return [
            'id'               => (int) $this->id,
            'kind'             => $kind,
            'kindLabel'        => $this->kindLabel(),
            'subjectId'        => (int) $this->subject_id,
            'title'            => $this->kindLabel(),
            'client'           => '',
            'location'         => '',
            'date'             => $day,
            'dateLabel'        => FormatUtils::date($day, 'D M j'),
            'allDay'           => (bool) $this->all_day,
            'startMinutes'     => $startMinutes,
            'endMinutes'       => $endMinutes,
            'startLabel'       => $startLabel,
            'timeLabel'        => $timeLabel,
            'spanDay'          => $spanDay,
            'spanDays'         => $spanDays,
            'multiDay'         => $multiDay,
            'firstDay'         => $firstDay,
            'lastDay'          => $lastDay,
            'spanLabel'        => $multiDay ? self::spanLabel($kind, $spanDay, $spanDays, $lastDay) : '',
            'status'           => $status,
            'statusLabel'      => self::statusLabelFor($kind, $status),
            'muted'            => $kind === self::KIND_VISIT && $status === ServiceVisit::STATUS_SKIPPED,
            'done'             => in_array($status, ['completed', 'complete'], true),
            'tentative'        => $kind === self::KIND_MEETING && in_array($status, ['pending', 'rescheduled'], true),
            'blocksTime'       => (bool) $this->blocks_time,
            'assigneeId'       => $assigneeId,
            'assigneeName'     => $assigneeName,
            'assigneeInitials' => self::initials($assigneeName),
            'logState'         => '',
            'logLabel'         => '',
            'url'              => '',
            'overlaps'         => false,
        ];
    }

    /**
     * The keys that need the subject, its client and the viewer:
     * title, client, log state and the link. A subject that could
     * not be read keeps its kind's fallback title and no link.
     *
     * @param array<string, bool> $links
     * @return array<string, mixed>
     */
    private function subjectDisplay(?AbstractModel $subject, int $viewer, string $today, array $links): array
    {
        $client     = AbstractClient::resolveById((int) $this->client_id);
        // The client's title ("Collins, Ava", or the company), as the
        // client list, search and pickers show it: one name everywhere
        // on the calendar.
        $clientName = $client ? trim((string) ($client->title ?? '')) : '';

        $shown = [
            'title'    => self::kinds()[(string) $this->kind]['fallbackTitle'] ?? $this->kindLabel(),
            'client'   => $clientName,
            'logState' => '',
            'logLabel' => '',
            'url'      => '',
        ];

        if ($subject instanceof ServiceVisit) {
            $shown['title']    = self::titleOr($subject->service()?->title, $shown['title']);
            $shown['logState'] = $subject->logState($today);
            $shown['logLabel'] = self::LOG_LABELS[$shown['logState']] ?? '';

            if ($viewer > 0 && Access::canActOn($subject, 'view', $viewer)) {
                $shown['url'] = $subject->adminEditUrl();
            }
        } elseif ($subject instanceof Meeting) {
            // Meetings have no admin page of their own; a core viewer
            // goes to the client the meeting is with.
            $shown['title'] = self::titleOr($subject->title, $shown['title']);
            $shown['url']   = !empty($links[self::KIND_MEETING]) && $client ? $client->adminEditUrl() : '';
        } elseif ($subject instanceof JobTask) {
            $shown['title'] = self::titleOr($subject->title, $shown['title']);
            $shown['url']   = !empty($links[self::KIND_TASK]) ? $subject->adminEditUrl() : '';
        } elseif ($subject instanceof Project) {
            $shown['title'] = self::titleOr($subject->title, $shown['title']);
            $shown['url']   = !empty($links[self::KIND_PROJECT]) ? $subject->adminEditUrl() : '';
        } elseif ($subject instanceof DescribesCalendarEntry) {
            // An app's own kind names its title and the link this
            // viewer may follow; the system viewer (0) gets no link.
            $described       = $subject->calendarDisplay($viewer, $today);
            $shown['title']  = self::titleOr($described['title'] ?? '', $shown['title']);
            $shown['client'] = $clientName !== '' ? $clientName : trim((string) ($described['client'] ?? ''));
            $shown['url']    = $viewer > 0 ? (string) ($described['url'] ?? '') : '';
        }

        return $shown;
    }

    /**
     * Which kinds the viewer may follow a link for. Meetings link to
     * their client, and tasks and projects to their own pages, all
     * at the core tier; the system viewer (0) gets no links.
     *
     * @return array<string, bool>
     */
    private static function linkAbilities(int $viewer): array
    {
        if ($viewer <= 0) {
            return [];
        }

        return [
            self::KIND_MEETING => user_can($viewer, Access::capabilityForModel(AbstractClient::class)),
            self::KIND_TASK    => user_can($viewer, Access::capabilityForModel(JobTask::class)),
            self::KIND_PROJECT => user_can($viewer, Access::capabilityForModel(Project::class)),
        ];
    }

    private function kindLabel(): string
    {
        return self::kinds()[(string) $this->kind]['label'] ?? ucfirst((string) $this->kind);
    }

    private static function titleOr(mixed $title, string $fallback): string
    {
        $title = trim((string) ($title ?? ''));

        return $title !== '' ? $title : $fallback;
    }

    private static function statusLabelFor(string $kind, string $status): string
    {
        return self::kinds()[$kind]['statuses'][$status] ?? ucfirst($status);
    }

    /**
     * First and last day of what this row belongs to. A visit row
     * is one day of its span, so the span is counted back from it;
     * a project's one row covers its span, ending the second before
     * ends_at (the midnight after its last day).
     *
     * @return array{0: string, 1: string}
     */
    private function spanBounds(string $kind, string $day, int $spanDay, int $spanDays): array
    {
        if ($kind === self::KIND_PROJECT) {
            $end  = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $this->ends_at, new DateTimeZone('UTC'));
            $last = $end ? $end->modify('-1 second')->format('Y-m-d') : $day;

            return [$day, max($day, $last)];
        }

        if ($kind === self::KIND_VISIT) {
            $first = self::shiftDay($day, 1 - $spanDay);

            return [$first, self::shiftDay($first, $spanDays - 1)];
        }

        return [$day, $day];
    }

    /**
     * Start and end on the row's own day, in minutes from midnight.
     * An all-day row, and one ending past midnight, end at 1440.
     *
     * @return array{0: int, 1: int}
     */
    private function minutes(): array
    {
        if ($this->all_day) {
            return [0, 1440];
        }

        $start = self::clockMinutes((string) $this->starts_at);
        $end   = substr((string) $this->ends_at, 0, 10) > $this->day()
            ? 1440
            : self::clockMinutes((string) $this->ends_at);

        return [$start, min(1440, max($start, $end))];
    }

    private static function clockMinutes(string $datetime): int
    {
        return (int) substr($datetime, 11, 2) * 60 + (int) substr($datetime, 14, 2);
    }

    /**
     * The start on its own ('9:00 AM') and the whole slot: the
     * meridiem once when both ends share it ('9:00–10:30 AM'),
     * otherwise twice ('11:30 AM–1:00 PM'). An untimed visit or
     * meeting is 'Anytime' (a day with no time chosen yet, filed
     * under Anytime; a meeting's duration still shows in its sheet);
     * a task or project, which has no time at all, is 'All day'.
     *
     * @return array{0: string, 1: string}
     */
    private function timeLabels(string $kind): array
    {
        if ($this->all_day) {
            return ['', in_array($kind, [self::KIND_VISIT, self::KIND_MEETING], true) ? 'Anytime' : 'All day'];
        }

        $startTime = substr((string) $this->starts_at, 11, 8);
        $endTime   = substr((string) $this->ends_at, 11, 8);

        $start    = FormatUtils::time($startTime, 'g:i');
        $startMer = FormatUtils::time($startTime, 'A');
        $end      = FormatUtils::time($endTime, 'g:i');
        $endMer   = FormatUtils::time($endTime, 'A');

        $sameHalf = $startMer === $endMer
            && substr((string) $this->ends_at, 0, 10) === $this->day();

        return [
            $start . ' ' . $startMer,
            $sameHalf
                ? $start . '–' . $end . ' ' . $endMer
                : $start . ' ' . $startMer . '–' . $end . ' ' . $endMer,
        ];
    }

    /**
     * 'Day 4 of 10 · ends Oct 18' for a visit, 'Through Oct 30' for
     * a project. Always the date, never a weekday: under a Mon–Sun
     * week strip a weekday six days out names a day already on the
     * strip, and the project row beside it says a date too.
     */
    private static function spanLabel(string $kind, int $spanDay, int $spanDays, string $lastDay): string
    {
        if ($kind === self::KIND_PROJECT) {
            return 'Through ' . FormatUtils::date($lastDay, 'M j');
        }

        if ($kind !== self::KIND_VISIT) {
            return '';
        }

        return 'Day ' . $spanDay . ' of ' . $spanDays . ' · ends ' . FormatUtils::date($lastDay, 'M j');
    }

    /**
     * 'AK' from 'Alex Kim': the first letters of the first two words
     * that start with a letter or digit, so 'Pat & Lee' reads 'PL',
     * not 'P&'.
     */
    private static function initials(string $name): string
    {
        $words    = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words    = preg_grep('/^[\p{L}\p{N}]/u', $words) ?: [];
        $initials = '';

        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_substr($word, 0, 1);
        }

        return mb_strtoupper($initials);
    }

    /** A Y-m-d date moved by whole days, in UTC so DST never bites. */
    private static function shiftDay(string $day, int $days): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        return $date ? $date->modify(sprintf('%+d days', $days))->format('Y-m-d') : $day;
    }

    // -- Calendar export

    /**
     * A subject's first (or only) row, whose uid and sequence the
     * per-record .ics links carry. Null when it has none.
     */
    public static function mainFor(string $subjectModel, int $subjectId): ?self
    {
        $repo = static::repo();

        return $repo instanceof CalendarEntryRepository
            ? $repo->findMain($subjectModel, $subjectId)
            : null;
    }

    /**
     * The staff mapping, for the personal feed and the .ics export
     * (Part 12): the title only, with the client name and LOCATION
     * added only for a person who opted into detail ($detail), and
     * never notes, prices or phone numbers. Same uid as the
     * per-record links, so each names the event the same way.
     *
     * Reads display() and the row's own columns and issues no query,
     * so a feed primes its window first (primeDisplay(), with
     * $places for the detail opt-in).
     */
    public function toIcsEvent(bool $detail = false): IcsEvent
    {
        $display = $this->display();
        $zone    = wp_timezone();

        $start  = $this->all_day ? null : $this->localTime((string) $this->starts_at);
        $allDay = $start === null;

        if ($allDay) {
            // Dates only, also for a start that cannot be read. An
            // all-day row ends at the midnight after its last day,
            // which is the exclusive end date iCalendar wants; one
            // that does not end after it starts still gets its day.
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', $this->day(), $zone)
                ?: new DateTimeImmutable('today', $zone);
            $last  = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $this->ends_at, 0, 10), $zone);
            $end   = ($last && $last > $start) ? $last : $start->modify('+1 day');
        } else {
            // An end that cannot be read, or runs backwards, leaves
            // IcsService to give the event its default length.
            $end = $this->localTime((string) $this->ends_at);
            $end = ($end && $end >= $start) ? $end : null;
        }

        $kind    = (string) $this->kind;
        $summary = (string) $display['title'];
        $client  = (string) $display['client'];

        // An app's own kind is titled by its subject, and Books titles a
        // row with a payee and what is owed ("Home Depot, $120.00 due").
        // A feed leaves the site on a link anyone holding it can read and
        // promises no prices, so such a row is its kind's own title
        // there, with the detail opt-in on or off (CALENDAR.md Part 12;
        // security pass 5, R12 1).
        if (!in_array($kind, [self::KIND_VISIT, self::KIND_MEETING, self::KIND_TASK, self::KIND_PROJECT], true)) {
            $summary = (string) (self::kinds()[$kind]['fallbackTitle'] ?? $this->kindLabel());
        }

        if ($detail && $client !== '') {
            $summary .= ' - ' . $client;
        }

        $status      = (string) ($this->status ?? '');
        $eventStatus = IcsEvent::STATUS_CONFIRMED;

        if ($kind === self::KIND_VISIT && $status === ServiceVisit::STATUS_SKIPPED) {
            $eventStatus = IcsEvent::STATUS_CANCELLED;
        } elseif ($kind === self::KIND_MEETING && in_array($status, ['pending', 'rescheduled'], true)) {
            $eventStatus = IcsEvent::STATUS_TENTATIVE;
        }

        return new IcsEvent(
            uid:          (string) $this->uid,
            start:        $start,
            summary:      $summary,
            end:          $end,
            allDay:       $allDay,
            description:  '',
            location:     $detail ? (string) $display['location'] : '',
            sequence:     (int) $this->sequence,
            lastModified: $this->localTime((string) $this->updated_at),
            status:       $eventStatus,
            transparent:  !(int) $this->blocks_time,
        );
    }

    /** A stored Y-m-d H:i:s, read in the site's time zone. */
    private function localTime(string $value): ?DateTimeImmutable
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, wp_timezone());

        return $time ?: null;
    }

    protected static function repositoryClass(): string
    {
        return CalendarEntryRepository::class;
    }
}
