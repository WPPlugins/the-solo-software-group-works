<?php
// src/Model/ServiceVisit.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Crm\Repository\ServiceLogRepository;
use TSSG\Works\Crm\Repository\ServiceVisitRepository;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Service\RecipientResolver;
use TSSG\Works\Service\TssgUserRecipient;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Crm\Service\ServiceReminderGates;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Crm\Traits\HasAddresses;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;

/**
 * Service visit -- one scheduled occurrence of a service. Most
 * are generated ahead of time from the service's cadence by the
 * GenerateServiceVisits cron (origin 'generated'); one added by
 * hand, and the replacement a reschedule writes, are 'manual'.
 * Only generated visits are pruned as off the grid or anchor it,
 * so a visit placed by hand survives a schedule change. The
 * after-action service log is a separate row tied back via
 * service_logs.visit_id (one log per visit).
 *
 * A visit covers one day, or up to MAX_SPAN_DAYS through
 * end_date, which is stored NULL for a single day. On a
 * multi-day visit the time and duration are a daily window.
 *
 * The visit declares its calendar entries, one per day, from the
 * same effective*() accessors the visit page, the reminders and
 * the .ics link read, so the calendar cannot disagree with them.
 * A rescheduled original declares nothing: its replacement
 * carries the chain's UID through root_visit_id.
 *
 * Visits are real rows: no draft, no soft delete. A visit that
 * goes is hard deleted and its entries are forgotten with it,
 * through ServiceVisitService::retireVisits() when a schedule
 * change or a reset prunes it, its service ends (a future scheduled
 * visit with no log and no bill), or a restore finds its day passed
 * in the trash, or through forceDelete().
 *
 * A trashed service keeps its visits as they are. They wait in the
 * trash with it (serviceTrashed()): no reminders, no new log, no
 * change, and no place on the calendar (its parent guard) or in a
 * list (ServiceVisitRepository::liveServicePredicate()).
 */
class ServiceVisit extends AbstractModel implements HasScheduledMessages, HasCalendarEntries, RowScoped
{
    use HasDateFilter;
    use SchedulesMessages;
    use DeclaresCalendarEntries;
    use HasAddresses;

    /** Per-instance cache for the resolved log lookup. */
    private ?ServiceLog $logCache = null;
    private bool $logLoaded = false;

    /** Per-instance cache for the parent service. */
    private ?Service $serviceCache = null;
    private bool $serviceLoaded = false;

    // -- Status constants

    public const STATUS_SCHEDULED   = 'scheduled';
    public const STATUS_SKIPPED     = 'skipped';
    public const STATUS_RESCHEDULED = 'rescheduled';
    public const STATUS_COMPLETED   = 'completed';

    /**
     * The staff reminders a visit queues for its effective assignee:
     * the pre-visit reminder and the incomplete-log nudge. A role
     * change that leaves the account without field access retires
     * both by recipient (ServiceVisitService::reconcileRemindersFor()).
     */
    public const SLUG_SERVICER_REMINDER = 'service-visit-servicer';
    public const SLUG_LOG_NUDGE         = 'service-log-incomplete';

    // -- Origin constants

    public const ORIGIN_GENERATED = 'generated';
    public const ORIGIN_MANUAL    = 'manual';

    // -- Servicer choices

    /**
     * What a servicer picker posts for "nobody, on purpose". A blank
     * choice is the service lead and a number is that person; this
     * one sets the unassigned flag (isUnassigned()).
     */
    public const ASSIGN_NONE = 'none';

    // -- Span and length limits

    /** Days a visit may cover, its start day included. */
    public const MAX_SPAN_DAYS = 31;

    /**
     * Bounds on duration_hours. The service and preset durations a
     * visit inherits are held to the same range.
     */
    public const MIN_DURATION_HOURS = 0.25;
    public const MAX_DURATION_HOURS = 24.0;

    /** owner_type on the visit's jobsite override address. */
    public const ADDRESS_OWNER_TYPE = 'service_visit';

    /**
     * The refusal when a reassignment or a timing change reaches a
     * skipped or moved visit (isLocked()): its servicer and time are
     * the record of what was planned.
     */
    public const LOCKED_REFUSAL = 'A skipped or moved visit keeps its servicer and time as recorded. Restore it first to change them.';

    /**
     * The refusal for any change to a visit, or a new log on it,
     * while its service is in the trash (serviceTrashed()).
     */
    public const TRASHED_REFUSAL = "This visit's service is in the trash. Restore the service first.";

    /** A 24-hour time, H:i or H:i:s; the hour may drop its zero. */
    private const TIME_PATTERN = '/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/';

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'scheduled_date'   => 'date',
            'assigned_user_id' => 'positive_int',
            'unassigned'       => 'bool',
            'skip_reason'       => 'plaintext',
            'reschedule_reason' => 'plaintext',
            'details'           => 'plaintext',
            'rescheduled_to'   => 'date',
            'rescheduled_from' => 'positive_int',
            'billed_invoice_id' => 'positive_int',
            'end_date'         => 'date',
            'root_visit_id'    => 'positive_int',
        ];
    }

    /**
     * Blank time and duration mean "inherit from the service", so
     * both sanitize to NULL rather than to a zero value. Mirrors
     * the pair on Service.
     *
     * A 24-hour time ('9:00', '09:00', '09:00:00') is written the
     * way the TIME column reads back, H:i:s, so a compare with the
     * stored value and the calendar window's two-digit hour both
     * hold. Anything else is left as typed for validateVisitTime()
     * to refuse.
     */
    protected function sanitizeVisitTime(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '') {
            return null;
        }

        if (preg_match(self::TIME_PATTERN, $v, $m)) {
            return sprintf('%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0);
        }

        return $v;
    }

    protected function sanitizeDurationHours(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $v = (float) $value;
        return $v > 0 ? round($v, 2) : null;
    }

    protected function fieldConstraints(): array
    {
        return [
            'status' => [
                'in' => fn() => array_keys(self::statuses()),
                'in_message' => 'Please select a valid visit status.',
            ],
            'skip_reason'       => ['max_length' => 500],
            'reschedule_reason' => ['max_length' => 500],
            'duration_hours'    => [
                'min_value'     => self::MIN_DURATION_HOURS,
                'max_value'     => self::MAX_DURATION_HOURS,
                'range_message' => 'Duration must be between 15 minutes and 24 hours.',
            ],
        ];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Validators (complex, non-declarative)

    /**
     * Only staff can hold a visit: the field tier, so a Servicer
     * qualifies. The picker is built from that same roster
     * (UserSettings::fieldUserOptions()), so the UI could never
     * offer anyone else; the guard is here for the write paths
     * that take an id directly, where an arbitrary WordPress
     * account would otherwise become the servicer of record and
     * the recipient of the visit reminder.
     */
    protected function validateAssignedUserId(mixed $value): true|ValidationError
    {
        $id = (int) ($value ?? 0);

        if ($id <= 0) {
            return true;
        }

        if (!Access::isFieldUser($id)) {
            return ValidationError::validation(
                field:   'assigned_user_id',
                message: 'That account has no staff access, so a visit cannot be assigned to it.',
            );
        }

        return true;
    }

    /**
     * The last day of a multi-day visit: no earlier than the visit's
     * own date, and no more than MAX_SPAN_DAYS days in all. Blank
     * means a single day. Measured against the scheduled_date the
     * visit holds, so a caller moving both sets the start first.
     */
    protected function validateEndDate(mixed $value): true|ValidationError
    {
        if (trim((string) ($value ?? '')) === '') {
            return true;
        }

        $end = self::parseDay((string) $value);
        if ($end === null) {
            return ValidationError::validation(
                field:   'end_date',
                message: 'Please enter a valid end date.',
            );
        }

        $start = self::parseDay((string) ($this->scheduled_date ?? ''));
        if ($start === null) {
            return true;
        }

        if ($end < $start) {
            return ValidationError::validation(
                field:   'end_date',
                message: 'The end date cannot be before the visit date.',
            );
        }

        if ($end > $start->modify('+' . (self::MAX_SPAN_DAYS - 1) . ' days')) {
            return ValidationError::validation(
                field:   'end_date',
                message: 'A visit can span at most ' . self::MAX_SPAN_DAYS . ' days.',
            );
        }

        return true;
    }

    /**
     * A visit's own time of day, on the 24-hour clock. Blank means
     * the visit follows the service's time.
     */
    protected function validateVisitTime(mixed $value): true|ValidationError
    {
        $v = trim((string) ($value ?? ''));

        if ($v === '' || preg_match(self::TIME_PATTERN, $v)) {
            return true;
        }

        return ValidationError::validation(
            field:   'visit_time',
            message: 'Please enter a time like 09:30.',
        );
    }

    /**
     * Back-stop the calendar token. Visits are created by the
     * generator, by reconcile, by hand, and by a reschedule, so
     * there is no single creation path to seed it from; healing it
     * on save covers all of them.
     *
     * An end date on the start day is stored as NULL, so a
     * single-day visit always reads the same way whichever path
     * wrote it.
     */
    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }

        $end = (string) ($this->end_date ?? '');
        if ($end !== ''
            && substr($end, 0, 10) === substr((string) $this->scheduled_date, 0, 10)
        ) {
            $this->end_date = null;
        }

        // A servicer of its own ends "unassigned", whichever path
        // set them, so the flag never outlives the decision.
        if ((int) ($this->assigned_user_id ?? 0) > 0) {
            $this->unassigned = 0;
        }
    }

    // -- Span

    /** The visit's last day: its end date, else its own date. */
    public function lastDate(): string
    {
        return (string) ($this->end_date ?: $this->scheduled_date);
    }

    /**
     * Days the visit covers, its start day included: 1 for a
     * single-day visit, never more than MAX_SPAN_DAYS. An end date
     * that does not parse or falls before the start counts as one
     * day, so a damaged row still shows on its own date.
     */
    public function spanDays(): int
    {
        $start = self::parseDay((string) ($this->scheduled_date ?? ''));
        $end   = self::parseDay((string) ($this->end_date ?? ''));

        if ($start === null || $end === null || $end <= $start) {
            return 1;
        }

        return min((int) $start->diff($end)->days + 1, self::MAX_SPAN_DAYS);
    }

    /**
     * A Y-m-d date (a DATE column, or the date part of a datetime)
     * as midnight UTC, or null when it is not a real calendar date.
     * UTC keeps day arithmetic clear of DST.
     */
    private static function parseDay(string $value): ?DateTimeImmutable
    {
        $date = substr(trim($value), 0, 10);
        $day  = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        return ($day !== false && $day->format('Y-m-d') === $date) ? $day : null;
    }

    /**
     * The visit this one became, following the reschedule chain
     * forward to whichever occurrence is live now. Returns itself
     * when it was never moved.
     *
     * A notice sent weeks ago names the visit as it stood then, so
     * its calendar link has to resolve to where that work actually
     * ended up rather than to a row that is now history. A visit
     * moved back onto an earlier day of its chain put that day's
     * original back on (ServiceVisitService::moveBack()), so no row
     * points back at it: the hop from it is the chain's row on the
     * day it was moved to. Capped, so a corrupted chain cannot loop.
     */
    public function currentOccurrence(): self
    {
        $repo   = new ServiceVisitRepository();
        $cursor = $this;

        for ($hop = 0; $hop < 20; $hop++) {
            if (!$cursor->isRescheduled()) {
                break;
            }

            $next = $repo->findReplacement((int) $cursor->id) ?? $cursor->movedBackTo($repo);
            if (!$next) {
                break;
            }

            $cursor = $next;
        }

        return $cursor;
    }

    /** The chain's row on the day this one was moved to, when that move put an earlier row back on. */
    private function movedBackTo(ServiceVisitRepository $repo): ?self
    {
        $day = (string) ($this->rescheduled_to ?? '');
        if ($day === '') {
            return null;
        }

        foreach ($repo->occupying((int) $this->service_id, $day, $day, [(int) $this->id]) as $row) {
            if ((string) $row->scheduled_date === $day && $row->calendarRootId() === $this->calendarRootId()) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Public .ics URL for this visit, shared by the client and the
     * servicer. Empty until the row has been saved once. The slash
     * follows the permalink structure, as
     * AbstractPublicController::publicUrl() adds it, so the link
     * answers without a canonical redirect first.
     */
    public function calendarUrl(): string
    {
        return empty($this->public_token)
            ? ''
            : home_url(user_trailingslashit('tssg/visit-ics/' . $this->public_token));
    }

    /**
     * The first visit of this one's reschedule chain, or the visit
     * itself when it was never moved. A moved visit keeps the
     * original's identity so a calendar client updates the event it
     * already holds instead of adding a second one.
     *
     * reschedule() stamps root_visit_id on the replacement (the
     * original's root, else the original), and the 1.1.0 upgrade
     * step backfills the chains made before it, so this reads a
     * column instead of walking rescheduled_from a query per hop.
     *
     * Until that step has run (it waits for the first admin request
     * after the update, and before dbDelta the column is not even
     * there) an older replacement holds no root, so one with a
     * rescheduled_from still takes the walk, capped at 20 hops and
     * stopping at a parent that is gone. Once the step has run every
     * replacement has a root, and the walk costs nothing.
     */
    public function calendarRootId(): int
    {
        if ($this->root_visit_id) {
            return (int) $this->root_visit_id;
        }

        $id     = (int) $this->id;
        $cursor = $this;

        for ($hop = 0; $hop < 20; $hop++) {
            $parentId = (int) ($cursor->rescheduled_from ?? 0);
            if ($parentId <= 0) {
                break;
            }

            $parent = self::find($parentId);
            if (!$parent) {
                break;
            }

            $id     = $parentId;
            $cursor = $parent;
        }

        return $id;
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_SCHEDULED   => 'Scheduled',
            self::STATUS_SKIPPED     => 'Skipped',
            self::STATUS_RESCHEDULED => 'Rescheduled',
            self::STATUS_COMPLETED   => 'Completed',
        ];
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return 'tssg-badge-visit-' . ($this->status ?: 'scheduled');
    }

    public function isScheduled(): bool   { return $this->status === self::STATUS_SCHEDULED; }
    public function isSkipped(): bool      { return $this->status === self::STATUS_SKIPPED; }
    public function isRescheduled(): bool  { return $this->status === self::STATUS_RESCHEDULED; }
    public function isCompleted(): bool    { return $this->status === self::STATUS_COMPLETED; }

    public function isUpcoming(): bool
    {
        return $this->isScheduled()
            && $this->scheduled_date
            && strtotime((string) $this->scheduled_date)
                >= strtotime(current_time('Y-m-d'));
    }

    // -- Display

    public function formattedDate(): string
    {
        return FormatUtils::date($this->scheduled_date);
    }

    /** The visit's name where a record names itself: its day, or its run of days. */
    public function displayTitle(): string
    {
        return $this->spanDays() > 1
            ? 'Visit ' . $this->formattedDates()
            : 'Visit on ' . $this->formattedDate();
    }

    /**
     * The visit's days as one string: formattedDate() for a single
     * day, and a range for a multi-day visit, "Oct 9 - Oct 18, 2026",
     * with both years when it crosses one ("Dec 28, 2026 - Jan 3,
     * 2027"). The last day is the one spanDays() counts to, so a
     * damaged end date reads as the one day it is drawn on.
     *
     * A plain hyphen, not a dash: this is {visit_date} in the text
     * messages, and an en dash, outside the GSM-7 alphabet, would
     * send the whole message in the costlier encoding.
     */
    public function formattedDates(): string
    {
        $days = $this->spanDays();

        if ($days <= 1) {
            return $this->formattedDate();
        }

        $first = (string) $this->scheduled_date;
        $last  = gmdate('Y-m-d', (int) strtotime($first . ' +' . ($days - 1) . ' days'));

        $sameYear = FormatUtils::date($first, 'Y') === FormatUtils::date($last, 'Y');

        return FormatUtils::date($first, $sameYear ? 'M j' : 'M j, Y')
            . ' - ' . FormatUtils::date($last, 'M j, Y');
    }

    /**
     * The WP user id responsible for this visit: the explicit
     * per-visit assignee, else the service manager fallback, else
     * 0. An unassigned visit has nobody: 0, the lead included, so
     * no reminder, double-booking check or personal calendar takes
     * it for theirs. Pass the manager id from a service-scoped
     * context to avoid loading the parent service per row.
     */
    public function assignedUserId(?int $managerFallbackId = null): int
    {
        if ($this->assigned_user_id) {
            return (int) $this->assigned_user_id;
        }

        if ($this->isUnassigned()) {
            return 0;
        }

        if ($managerFallbackId !== null) {
            return (int) $managerFallbackId;
        }

        $service = $this->service();
        return $service ? (int) ($service->assigned_to ?? 0) : 0;
    }

    /**
     * Whether the user is this visit's effective assignee: its own
     * servicer, else the service lead. The same rule as the
     * calendar row's user_id and the reminders. $leadId is the
     * service lead from a service-scoped context, as for
     * assignedUserId(). Access::canActOn() is the only caller that
     * applies tier rules to the answer.
     */
    public function isAssignedTo(int $userId, ?int $leadId = null): bool
    {
        return $userId > 0 && $this->assignedUserId($leadId) === $userId;
    }

    /**
     * Whether the user is the lead of this visit's service (its
     * assigned_to), whoever holds the visit itself. Tier rules are
     * Access::canActOn()'s, as for isAssignedTo().
     */
    public function isLedBy(int $userId): bool
    {
        return $userId > 0
            && (int) ($this->service()?->assigned_to ?? 0) === $userId;
    }

    /**
     * Who may act on this visit (Access::canActOn()): managers see
     * and manage every visit; the service lead, while still core
     * tier, sees, logs and manages it; the effective assignee (the
     * visit's own, else the lead's account) sees and logs it while
     * they hold the field tier. Manage covers schedule, move, skip,
     * restore, assign, timing, visit details, client notices, and
     * log delete and restore.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        if (Access::canViewAllSchedules($userId)) {
            return true;
        }

        $leads = $this->isLedBy($userId) && Access::isCrmUser($userId);

        if ($ability === 'manage') {
            return $leads;
        }

        return $leads || ($this->isAssignedTo($userId) && Access::isFieldUser($userId));
    }

    /**
     * CRM display name of the responsible user, or '' when none
     * is resolvable.
     */
    public function assigneeName(?int $managerFallbackId = null): string
    {
        $id = $this->assignedUserId($managerFallbackId);
        return $id > 0 ? UserSettings::displayName($id) : '';
    }

    /**
     * Left with no servicer on purpose: nobody holds the visit, the
     * service lead included, until someone is picked. The flag
     * counts only while the visit has no servicer of its own.
     */
    public function isUnassigned(): bool
    {
        return (int) ($this->assigned_user_id ?? 0) <= 0 && !empty($this->unassigned);
    }

    /**
     * What a page or a list calls the servicer: their name,
     * 'Unassigned' when nobody holds the visit on purpose, or ''.
     */
    public function assigneeLabel(?int $managerFallbackId = null): string
    {
        return $this->isUnassigned() ? 'Unassigned' : $this->assigneeName($managerFallbackId);
    }

    /**
     * Whether a per-visit technician was set (distinct from the
     * service manager default).
     */
    public function hasCustomAssignee(): bool
    {
        return (int) ($this->assigned_user_id ?? 0) > 0;
    }

    /**
     * Banner variant for a visit that is no longer actionable, or
     * '' for one that still is. Drives the status banner and the
     * read-only state of the visit page together, so the two can
     * never disagree.
     */
    public function bannerVariant(): string
    {
        return match ($this->status) {
            self::STATUS_RESCHEDULED => 'rescheduled',
            self::STATUS_SKIPPED     => 'skipped',
            default                  => '',
        };
    }

    /** The operator's reason for the current banner variant. */
    public function bannerReason(): string
    {
        return match ($this->status) {
            self::STATUS_RESCHEDULED => (string) ($this->reschedule_reason ?? ''),
            self::STATUS_SKIPPED     => (string) ($this->skip_reason ?? ''),
            default                  => '',
        };
    }

    /**
     * Whether the visit is past the point of editing. A moved or
     * skipped visit is history: its technician, notes, time, and
     * address are the record of what was planned, not fields to
     * keep changing.
     */
    public function isLocked(): bool
    {
        return $this->isRescheduled() || $this->isSkipped();
    }

    /**
     * Whether the visit's service is in the trash. Its visits wait
     * there with it, as they were, until a restore brings them back,
     * so meanwhile none is changed, logged or reminded about.
     */
    public function serviceTrashed(): bool
    {
        return (bool) $this->service()?->isDeleted();
    }

    /**
     * Take a freshly read copy of this visit's row as this object's
     * state, as if it had just been loaded. A booking re-reads its
     * row under the lock and adopts it, so its check and its write
     * see the row as stored, and the caller's object then reports
     * what was written.
     */
    public function adopt(ServiceVisit $row): void
    {
        $this->attributes = $row->attributes;
        $this->original   = $row->original;
        $this->logCache   = null;
        $this->logLoaded  = false;
    }

    // -- Effective values (per-visit override, else the service)

    /**
     * The service this visit belongs to, preferring one the caller
     * already holds so a loop over visits does not reload it per
     * row.
     */
    private function resolveService(?Service $service = null): ?Service
    {
        return $service ?? $this->service();
    }

    /**
     * Time of day for this visit: its own override, else the
     * service default. Null when neither is set, which suppresses
     * the time from reminders entirely.
     */
    public function effectiveTime(?Service $service = null): ?string
    {
        if (!empty($this->visit_time)) {
            return (string) $this->visit_time;
        }

        $service = $this->resolveService($service);
        $time    = $service->service_time ?? null;

        return !empty($time) ? (string) $time : null;
    }

    /** Duration in hours for this visit, or null when unset. */
    public function effectiveDuration(?Service $service = null): ?float
    {
        if ($this->duration_hours !== null && $this->duration_hours !== '') {
            return (float) $this->duration_hours;
        }

        $service  = $this->resolveService($service);
        $duration = $service->duration_hours ?? null;

        return ($duration !== null && $duration !== '')
            ? (float) $duration
            : null;
    }

    /**
     * Where this visit happens: its own jobsite override when that
     * carries a street, else the parent service jobsite. Null when
     * neither does.
     *
     * The single definition of the address cascade. Reminders, the
     * visit page, and its info panel all read it here so they can
     * never disagree about which address a visit uses.
     *
     * A read only: the service's jobsite is looked up without
     * AbstractJob::jobsiteAddress(), which creates an empty row
     * when the service has none.
     */
    public function effectiveJobsite(?Service $service = null): ?Address
    {
        $override = $this->addressOrNull('jobsite');
        if ($override && $override->hasStreet()) {
            return $override;
        }

        $service = $this->resolveService($service);
        $jobsite = $service?->addressOrNull('jobsite');

        return ($jobsite && $jobsite->hasStreet()) ? $jobsite : null;
    }

    /** True when this visit overrides the service jobsite. */
    public function hasJobsiteOverride(): bool
    {
        $override = $this->addressOrNull('jobsite');

        return $override !== null && $override->hasStreet();
    }

    // -- Relations

    /**
     * The parent service, loaded once per instance. A list primes
     * it for every row in one query (primeServices()), so reading
     * it per row costs nothing.
     */
    public function service(): ?Service
    {
        if ($this->serviceLoaded) {
            return $this->serviceCache;
        }

        if (!$this->service_id) {
            return null;
        }

        $this->serviceLoaded = true;
        $this->serviceCache  = Service::find((int) $this->service_id);

        return $this->serviceCache;
    }

    /** Hand this visit the service it belongs to, with no query. */
    public function primeService(?Service $service): void
    {
        $this->serviceCache  = $service;
        $this->serviceLoaded = true;
    }

    /**
     * The after-action log for this visit, or null when none has
     * been created yet.
     */
    public function log(): ?ServiceLog
    {
        if ($this->logLoaded) {
            return $this->logCache;
        }

        $this->logLoaded = true;
        $this->logCache  = $this->id
            ? (new ServiceLogRepository())->findByVisitId((int) $this->id)
            : null;

        return $this->logCache;
    }

    public function hasLog(): bool
    {
        return $this->log() !== null;
    }

    /**
     * Whether the generator made this visit and nobody has put
     * anything into it since: no servicer (nor left unassigned), no
     * per-visit time or duration, no extra days, no notes, no log.
     * Removing an untouched visit loses nothing, which is what lets
     * a schedule change during setup proceed without asking.
     *
     * The log lookup is last so the cheap column tests short
     * circuit before any query runs.
     */
    public function isUntouched(): bool
    {
        return empty($this->assigned_user_id)
            && empty($this->unassigned)
            && empty($this->details)
            && empty($this->visit_time)
            && ($this->duration_hours === null || $this->duration_hours === '')
            && empty($this->end_date)
            && !$this->hasLog();
    }

    // -- Batch priming

    /**
     * Load the parent service of every visit in one query, so a
     * list that reads service() per row runs none. A visit already
     * holding its service is left alone, and $service, when the
     * caller has it, covers its own visits with no query at all. A
     * service that no longer exists is cached as null, which is
     * what service() would answer.
     *
     * @param self[] $visits
     */
    public static function primeServices(array $visits, ?Service $service = null): void
    {
        $pending = [];

        foreach ($visits as $visit) {
            if (!$visit instanceof self || !$visit->id || $visit->serviceLoaded) {
                continue;
            }

            $serviceId = (int) ($visit->service_id ?? 0);
            if ($serviceId <= 0) {
                continue;
            }

            if ($service && (int) $service->id === $serviceId) {
                $visit->primeService($service);
                continue;
            }

            $pending[$serviceId][] = $visit;
        }

        if (empty($pending)) {
            return;
        }

        $found = [];
        foreach (Service::repo()?->findByIds(array_keys($pending)) ?? [] as $row) {
            if ($row instanceof Service) {
                $found[(int) $row->id] = $row;
            }
        }

        foreach ($pending as $serviceId => $group) {
            foreach ($group as $visit) {
                $visit->primeService($found[$serviceId] ?? null);
            }
        }
    }

    /**
     * Load the log of every visit in one query, so a list that
     * reads log() or logState() per row runs none. A visit with no
     * live log is cached as having none.
     *
     * @param self[] $visits
     */
    public static function primeLogs(array $visits): void
    {
        $pending = [];

        foreach ($visits as $visit) {
            if ($visit instanceof self && $visit->id && !$visit->logLoaded) {
                $pending[] = $visit;
            }
        }

        if (empty($pending)) {
            return;
        }

        $logs = (new ServiceLogRepository())->findByVisitIds(
            array_map(static fn(self $visit): int => (int) $visit->id, $pending)
        );

        foreach ($pending as $visit) {
            $visit->logCache  = $logs[(int) $visit->id] ?? null;
            $visit->logLoaded = true;
        }
    }

    /**
     * Services and logs together: two queries for a whole visit
     * list, whatever its length.
     *
     * @param self[] $visits
     */
    public static function primeRelations(array $visits, ?Service $service = null): void
    {
        self::primeServices($visits, $service);
        self::primeLogs($visits);
    }

    /**
     * CalendarReconciler::reconcileMany() calls this before it
     * reconciles a batch, so the declarations read their services
     * from one query.
     *
     * @param self[] $visits
     */
    public static function primeCalendarBatch(array $visits): void
    {
        self::primeServices($visits);
    }

    // -- Log state

    public const LOG_DONE      = 'done';
    public const LOG_OPEN      = 'open';
    public const LOG_LOCKED    = 'locked';
    public const LOG_AVAILABLE = 'available';
    public const LOG_NOT_YET   = 'not_yet';

    /**
     * Where this visit stands with its after-action log, checked in
     * this order:
     *
     *   done       a completed log exists           View log
     *   open       an incomplete log exists         Continue log
     *   locked     skipped or rescheduled, no log,  nothing
     *              or its service is in the trash
     *   not_yet    the visit date is in the future  "Starts Thu"
     *   available  scheduled, today or earlier      Create log
     *
     * A log already attached wins over the visit's status, so a
     * visit skipped or moved with a log keeps View or Continue;
     * locked only withholds Create. Anything else is locked too: a
     * completed visit with no live log means its log was trashed,
     * and a second one must not start while the first can still be
     * restored.
     *
     * $today is passed in so a list renders every row against one
     * date.
     */
    public function logState(string $today): string
    {
        $log = $this->log();
        if ($log) {
            return $log->isCompleted() ? self::LOG_DONE : self::LOG_OPEN;
        }

        if ($this->isSkipped() || $this->isRescheduled() || $this->serviceTrashed()) {
            return self::LOG_LOCKED;
        }

        if ((string) $this->scheduled_date > $today) {
            return self::LOG_NOT_YET;
        }

        if ($this->isScheduled()) {
            return self::LOG_AVAILABLE;
        }

        return self::LOG_LOCKED;
    }

    /**
     * When a future visit's log opens: "Starts Thu" within the
     * coming week, "Starts Mar 4" beyond it. Empty for a visit
     * dated today or earlier.
     */
    public function logStartsLabel(string $today): string
    {
        $date = (string) $this->scheduled_date;
        if ($date <= $today) {
            return '';
        }

        $weekOut = gmdate('Y-m-d', strtotime($today . ' +6 days'));

        return $date <= $weekOut
            ? 'Starts ' . FormatUtils::date($date, 'D')
            : 'Starts ' . FormatUtils::date($date, 'M j');
    }

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'               => static::statuses(),
            'scheduled_date_range' => static::getDateRangeOptions(),
            default                => [],
        };
    }

    // -- Static convenience

    /** @return static[] */
    public static function findForPanel(int $serviceId): array
    {
        return static::repo()?->upcoming($serviceId, 3) ?? [];
    }

    // -- Per-visit jobsite override (HasAddresses, polymorphic)

    public function addressOwnerType(): string
    {
        return self::ADDRESS_OWNER_TYPE;
    }

    public function availableAddressRoles(): array
    {
        return ['jobsite'];
    }

    public function primaryAddressRole(): string
    {
        return 'jobsite';
    }

    // -- Scheduled reminders

    /**
     * The reminders a scheduled visit should have queued: the
     * client visit reminder and, when a servicer with staff access
     * (the field tier) is assigned, the servicer reminder and (if
     * the service opts in) the incomplete-log nudge. A
     * visit that is skipped, rescheduled, completed, or whose
     * service is not active wants none, so the reconciler cancels
     * any that were queued. A visit whose service is in the trash
     * wants none either, so a reconcile made meanwhile cannot revive
     * what the trash retired; the restore's reconcile does.
     *
     * Timing comes from the parent service: the client and servicer
     * reminders fire reminder_days_before the visit at 9am, the
     * incomplete nudge the morning after its last day (lastDate()),
     * so a multi-day visit is not chased while the work is under
     * way. Output is a pure function
     * of stored state; dispatch-time conditions live in the gates.
     */
    public function desiredSchedules(): array
    {
        if (!$this->isScheduled() || !$this->scheduled_date) {
            return [];
        }

        $service = $this->service();
        if (!$service || $service->isDeleted()) {
            return [];
        }

        $client = RecipientResolver::forClientId(
            $service->client_id,
            $service->contact_id
        );

        $servicerId = $this->assignedUserId((int) ($service->assigned_to ?? 0));
        $servicer   = ($servicerId > 0 && Access::isFieldUser($servicerId))
            ? TssgUserRecipient::resolveById($servicerId)
            : null;

        $context = [
            'visit_id'   => (int) $this->id,
            'service_id' => (int) $service->id,
            'client_id'  => (int) ($service->client_id ?? 0),
        ];

        // The nudge waits for the visit's last day, as the calendar's
        // needs-log rule does: a multi-day visit is still under way
        // the morning after its first.
        $lead    = max(0, (int) ($service->reminder_days_before ?? 1));
        $visitTs = strtotime((string) $this->scheduled_date);
        $remindAt   = gmdate('Y-m-d 09:00:00', strtotime("-{$lead} days", $visitTs));
        $followUpAt = gmdate('Y-m-d 09:00:00', strtotime('+1 day', strtotime($this->lastDate())));

        $entries = [];

        if ($client) {
            $entries[] = [
                'slug'          => 'service-visit-reminder',
                'scheduled_for' => $remindAt,
                'context'       => $context,
                'recipient'     => $client,
                'gate'          => [ServiceReminderGates::class, 'visitActive'],
            ];
        }

        if ($servicer) {
            $entries[] = [
                'slug'          => self::SLUG_SERVICER_REMINDER,
                'scheduled_for' => $remindAt,
                'context'       => $context,
                'recipient'     => $servicer,
                'gate'          => [ServiceReminderGates::class, 'visitActive'],
            ];

            if ($service->remind_incomplete_log) {
                $entries[] = [
                    'slug'          => self::SLUG_LOG_NUDGE,
                    'scheduled_for' => $followUpAt,
                    'context'       => $context,
                    'recipient'     => $servicer,
                    'gate'          => [ServiceReminderGates::class, 'logIncomplete'],
                ];
            }
        }

        // Drop any reminder whose fire date already predates today, so a
        // just-created service with imminent or back-dated visits cannot
        // queue a reminder that the next worker tick fires immediately.
        // Date-granular on purpose: a reminder due earlier today still
        // fires today and is never cancelled by a concurrent reconcile.
        $today   = current_time('Y-m-d');
        $entries = array_values(array_filter(
            $entries,
            static fn(array $e): bool => substr((string) $e['scheduled_for'], 0, 10) >= $today
        ));

        return $entries;
    }

    // -- Calendar entries

    /**
     * One entry per day the visit covers. Time and length come from
     * effectiveTime() and effectiveDuration(), the person from
     * assignedUserId(), so the calendar reads exactly what the visit
     * page and the reminders read. No time makes each day all-day.
     *
     * Only a timed visit that is scheduled or completed blocks time;
     * a skipped one is still declared, so it shows muted. A
     * rescheduled original declares nothing, because its
     * replacement carries the chain's UID (calendarRootId()). Reads
     * no paid class, so the free build declares the same rows.
     */
    public function calendarEntries(): array
    {
        if (!$this->id || !$this->scheduled_date || $this->isRescheduled()) {
            return [];
        }

        $start = self::parseDay((string) $this->scheduled_date);
        if ($start === null) {
            return [];
        }

        $service  = $this->service();
        $time     = $this->effectiveTime($service);
        $hours    = $this->effectiveDuration($service);
        $leadId   = (int) ($service->assigned_to ?? 0);
        $userId   = $this->assignedUserId($leadId);
        $clientId = (int) ($service->client_id ?? 0);
        $jobId    = (int) ($this->service_id ?? 0);
        $root     = $this->calendarRootId();
        $days     = $this->spanDays();
        $status   = (string) ($this->status ?? '');
        $blocks   = ($time !== null && ($this->isScheduled() || $this->isCompleted())) ? 1 : 0;

        $entries = [];

        for ($day = 1; $day <= $days; $day++) {
            $date   = $start->modify('+' . ($day - 1) . ' days')->format('Y-m-d');
            $window = $this->calendarWindow($date, $time, $hours);

            if ($window === null) {
                continue;
            }

            $entries[] = [
                'entry_key'    => CalendarEntry::entryKey($day),
                'kind'         => CalendarEntry::KIND_VISIT,
                'status'       => $status !== '' ? $status : null,
                'user_id'      => $userId ?: null,
                'lead_user_id' => $leadId ?: null,
                'client_id'    => $clientId ?: null,
                'job_id'       => $jobId ?: null,
                'starts_at'    => $window['starts_at'],
                'ends_at'      => $window['ends_at'],
                'all_day'      => $window['all_day'],
                'blocks_time'  => $blocks,
                'span_day'     => $day,
                'span_days'    => $days,
                'uid'          => CalendarEntry::uid(CalendarEntry::KIND_VISIT, $root, $day),
            ];
        }

        return $entries;
    }

    public function defaultRecipient(): ?object
    {
        $service = $this->service();

        return $service
            ? RecipientResolver::forClientId($service->client_id, $service->contact_id)
            : null;
    }

    /** Admin edit URL for this visit. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-service-visit-edit&id=' . $this->id);
    }

    protected static function repositoryClass(): string
    {
        return ServiceVisitRepository::class;
    }
}