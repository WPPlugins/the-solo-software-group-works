<?php
// src/Repository/ServiceVisitRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are recorded by UpgradeRunner or logged, never written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Database\Tables\AddressTable;
use TSSG\Works\Crm\Database\Tables\JobTable;
use TSSG\Works\Crm\Database\Tables\ServiceLogTable;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\PreparedFilter;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for service visits.
 *
 * Visits have neither a draft nor a deleted_at column, and removal
 * of a future scheduled visit is a hard delete. Owns the generation
 * cursor (MAX scheduled_date), the grid phase anchor (MIN
 * scheduled_date of the generated visits), the generator's
 * taken-day lists, the booking check's same-service lookup
 * (occupying()), and the displayed next-service-date source (MIN
 * upcoming scheduled date).
 *
 * Reads are unscoped: scheduled tasks run on whatever request
 * comes in, so find() and the system's reads see every visit.
 * A list narrows itself to the viewer through scopeToAssignee(),
 * and the service panel's reads take the viewer as an argument.
 *
 * A trashed service keeps its visits, which wait in the trash with
 * it. Every read that lists visits as work leaves them out
 * (liveServicePredicate()): the paginated list and its counts
 * (scopeForViewMode()), the service panel's reads, the assistant's
 * open visits, a role change's walk and the .ics link's token
 * lookup. The engine's per-service reads take a service its caller
 * already holds, and the engine does nothing for a trashed one.
 */
final class ServiceVisitRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_service_visits';
    protected ?string $modelClass = ServiceVisit::class;

    /**
     * Ceiling on the root backfill's hop passes. Each pass moves
     * every chain one hop closer to its first visit, and a chain is
     * as long as the number of times one visit was moved.
     */
    private const ROOT_BACKFILL_PASSES = 20;

    /**
     * Key of the viewer scope in a FilterCollection, so a second
     * scopeToAssignee() replaces the first rather than stacking.
     */
    public const SCOPE_FILTER = 'assignee_scope';

    /**
     * No draft and no deleted_at column: every visit is a real
     * row, so the list shows them directly in all modes, except a
     * trashed service's, which wait in the trash with it. Every
     * viewer, managers included, since the trash is not a scope.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        self::applyLiveService($query);
    }

    /**
     * The visits whose service is not in the trash, as a WHERE
     * predicate and its params. $alias qualifies the column ('' leaves
     * it bare), so the assistant's query builder can use the same rule
     * on an aliased table. The column sits outside the subquery, so a
     * bare name can only mean the visit's own.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function liveServicePredicate(string $alias = ''): array
    {
        $a = $alias === '' ? '' : $alias . '.';

        return [
            "{$a}service_id NOT IN (SELECT live_j.id FROM %i AS live_j WHERE live_j.deleted_at IS NOT NULL)",
            [JobTable::tableName()],
        ];
    }

    /** liveServicePredicate() on a builder. */
    private static function applyLiveService(QueryBuilder $query): QueryBuilder
    {
        [$sql, $params] = self::liveServicePredicate();

        return $query->wherePrepared($sql, ...$params);
    }

    /**
     * The visit an .ics link names, unless its service is in the
     * trash: the link answers as for a visit no longer scheduled
     * until the service is restored.
     */
    public function findByToken(string $token): ?AbstractModel
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $rows = $this->execute(
            self::applyLiveService(
                $this->query()
                    ->filter('public_token', $token)
                    ->limit(1)
            )
        );

        return $rows[0] ?? null;
    }

    /**
     * Generation cursor: the latest scheduled_date over every
     * visit for the service, any status. Null when none exist.
     */
    public function maxScheduledDate(int $serviceId): ?string
    {
        $val = $this->aggregate(
            $this->query()->filter('service_id', $serviceId),
            'MAX',
            'scheduled_date'
        );

        return ($val !== null && $val !== '') ? (string) $val : null;
    }

    /**
     * Grid phase anchor: the earliest scheduled_date over the
     * service's generated visits, any status. Reconcile phases the
     * frequency grid here so the cadence rhythm stays fixed when
     * the start date moves. A visit added by hand or moved by a
     * reschedule is manual and never counts, so an early one cannot
     * re-phase the cadence (E2). Null when none exist.
     *
     * The first generated row in date order rather than a MIN, so
     * uniq_service_date answers it by walking the service's days
     * from the earliest and stopping at the first generated one; a
     * MIN with the origin filter read every row of the service.
     */
    public function minScheduledDate(int $serviceId): ?string
    {
        [$sql, $params] = $this->query()
            ->select('scheduled_date')
            ->filter('service_id', $serviceId)
            ->filter('origin', ServiceVisit::ORIGIN_GENERATED)
            ->sortBy('scheduled_date', 'ASC')
            ->limit(1)
            ->toSelectSql();

        $val = $this->db->get_var($this->db->prepare($sql, $params));

        return ($val !== null && $val !== '') ? (string) $val : null;
    }

    /**
     * Source for next_service_date: the earliest still-scheduled
     * visit on or after today. Null when none upcoming.
     */
    public function earliestUpcomingScheduledDate(int $serviceId): ?string
    {
        $val = $this->aggregate(
            $this->query()
                ->filter('service_id', $serviceId)
                ->filter('status', ServiceVisit::STATUS_SCHEDULED)
                ->wherePrepared('scheduled_date >= %s', current_time('Y-m-d')),
            'MIN',
            'scheduled_date'
        );

        return ($val !== null && $val !== '') ? (string) $val : null;
    }

    /**
     * Whether a visit already exists for this service on this
     * date (any status). Backs the handlers' dup guard alongside
     * the unique key; the generator reads the same rule for a
     * whole pass through scheduledDatesFrom().
     */
    public function existsForDate(int $serviceId, string $date): bool
    {
        return $this->executeCount(
            $this->query()
                ->filter('service_id', $serviceId)
                ->filter('scheduled_date', $date)
        ) > 0;
    }

    /**
     * The start day of every visit of the service dated $from
     * onward, any status: the days uniq_service_date holds (H1b).
     * A skipped or rescheduled row keeps its day as surely as a
     * scheduled one, so the generator never tries to land there.
     *
     * @return string[] Y-m-d
     */
    public function scheduledDatesFrom(int $serviceId, string $from): array
    {
        [$sql, $params] = $this->query()
            ->select('scheduled_date')
            ->filter('service_id', $serviceId)
            ->wherePrepared('scheduled_date >= %s', $from)
            ->sortBy('scheduled_date', 'ASC')
            ->toSelectSql();

        return array_map(
            'strval',
            $this->db->get_col($this->db->prepare($sql, $params))
        );
    }

    /**
     * The multi-day spans of the service's scheduled and completed
     * visits that reach $from or later, as [first day, last day]
     * inclusive (H1). A span that started before $from but runs
     * past it is included. Single-day visits are left out: their
     * one day is already in scheduledDatesFrom(). Skipped and
     * rescheduled visits hold their start day only, so their spans
     * block nothing. A span reaching $from starts no earlier than
     * MAX_SPAN_DAYS before it (spanFloor()), which bounds the read
     * on uniq_service_date to a month of the service's history.
     *
     * @return array<int, array{0:string, 1:string}>
     */
    public function spansFrom(int $serviceId, string $from): array
    {
        [$sql, $params] = $this->query()
            ->select('scheduled_date, end_date')
            ->filter('service_id', $serviceId)
            ->wherePrepared('scheduled_date >= %s', self::spanFloor($from))
            ->wherePrepared(
                'status IN (%s, %s)',
                ServiceVisit::STATUS_SCHEDULED,
                ServiceVisit::STATUS_COMPLETED
            )
            ->where('end_date IS NOT NULL')
            ->wherePrepared('end_date >= %s', $from)
            ->sortBy('scheduled_date', 'ASC')
            ->toSelectSql();

        $rows = $this->db->get_results($this->db->prepare($sql, $params), ARRAY_N);

        return array_map(
            static fn(array $row): array => [(string) $row[0], (string) $row[1]],
            $rows ?: []
        );
    }

    /**
     * The span-aware H1/H1b lookup behind a booking check: the
     * service's visits that hold a day in [$first, $last]. A
     * scheduled or completed visit holds every day of its span
     * (H1); any visit, whatever its status, holds its start day,
     * the day uniq_service_date keys on, so a skipped or moved row
     * on $first comes back too (H1b). The visit being changed, and
     * on a reschedule its original, are passed in $excludeIds so a
     * visit never collides with itself. Ordered by date. Floored at
     * spanFloor($first), outside the OR: nothing that starts earlier
     * can reach $first, and the floor keeps the read to a month of
     * the service's days on uniq_service_date.
     *
     * @param int[] $excludeIds
     * @return ServiceVisit[]
     */
    public function occupying(int $serviceId, string $first, string $last, array $excludeIds = []): array
    {
        $query = $this->query()
            ->filter('service_id', $serviceId)
            ->wherePrepared('scheduled_date >= %s', self::spanFloor($first))
            ->wherePrepared(
                '((status IN (%s, %s) AND scheduled_date <= %s AND COALESCE(end_date, scheduled_date) >= %s)'
                    . ' OR scheduled_date = %s)',
                ServiceVisit::STATUS_SCHEDULED,
                ServiceVisit::STATUS_COMPLETED,
                $last,
                $first,
                $first
            );

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $excludeIds),
            static fn($id) => $id > 0
        )));

        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $query->where($this->db->prepare("id NOT IN ({$placeholders})", ...$ids));
        }

        return $this->execute($query->sortBy('scheduled_date', 'ASC'));
    }

    /**
     * Scheduled visits whose last day is $from or later (today when
     * null), logged or not, so a multi-day visit that started before
     * $from is included. Ordered ascending.
     *
     * Not the prune set any more; futurePrunable() is. This stays
     * unfiltered because reconcileVisitReminders() must reach the
     * logged visits too: a visit with an open log still has its
     * reminders queued, and they follow the service like any other.
     * That caller passes yesterday, since a visit's incomplete-log
     * nudge is queued for the morning after its last day. Floored
     * at spanFloor($from), as spansFrom() is.
     *
     * @return ServiceVisit[]
     */
    public function futureScheduled(int $serviceId, ?string $from = null): array
    {
        $from ??= current_time('Y-m-d');

        return $this->execute(
            $this->query()
                ->filter('service_id', $serviceId)
                ->wherePrepared('scheduled_date >= %s', self::spanFloor($from))
                ->filter('status', ServiceVisit::STATUS_SCHEDULED)
                ->wherePrepared('COALESCE(end_date, scheduled_date) >= %s', $from)
                ->sortBy('scheduled_date', 'ASC')
        );
    }

    /**
     * Upcoming scheduled visits that hold no log and no bill, the
     * only ones a bulk removal may take. The prune set for
     * reconcile() and previewRemovals(), and what stopFuture() drops
     * when the stream ends. Ordered ascending.
     *
     * A trashed log still counts: it can be restored, and the
     * restore needs the visit it was written against to be there.
     * A visit billed in the field before its log is kept the same
     * way: its invoice names it, and the work is still owed.
     * The builder writes FROM without an alias when nothing is
     * joined, so the subquery correlates on the bound table name.
     *
     * $generatedOnly narrows the set to the visits the generator
     * wrote. A cadence change passes it, so a visit added by hand or
     * moved by a reschedule survives off the grid (E1); a service
     * that ends does not, and drops its log-less manual visits too.
     *
     * @return ServiceVisit[]
     */
    public function futurePrunable(int $serviceId, bool $generatedOnly): array
    {
        $query = $this->query()
            ->filter('service_id', $serviceId)
            ->filter('status', ServiceVisit::STATUS_SCHEDULED)
            ->wherePrepared('scheduled_date >= %s', current_time('Y-m-d'))
            ->where('billed_invoice_id IS NULL')
            ->wherePrepared(
                'NOT EXISTS (SELECT 1 FROM %i AS l WHERE l.visit_id = %i.id)',
                ServiceLogTable::tableName(),
                $this->table
            )
            ->sortBy('scheduled_date', 'ASC');

        if ($generatedOnly) {
            $query->filter('origin', ServiceVisit::ORIGIN_GENERATED);
        }

        return $this->execute($query);
    }

    /**
     * The scheduled visits whose last day fell in [$from, $before)
     * and that hold no log and no bill, by id: work a restored service
     * missed while it sat in the trash ($from its trash day, $before
     * today), which never happened. Floored at spanFloor($from), as
     * futureScheduled() is, so the read has a range on
     * uniq_service_date.
     *
     * @return int[]
     */
    public function passedBetween(int $serviceId, string $from, string $before): array
    {
        [$sql, $params] = $this->query()
            ->select('id')
            ->filter('service_id', $serviceId)
            ->filter('status', ServiceVisit::STATUS_SCHEDULED)
            ->wherePrepared('scheduled_date >= %s', self::spanFloor($from))
            ->wherePrepared('COALESCE(end_date, scheduled_date) >= %s', $from)
            ->wherePrepared('COALESCE(end_date, scheduled_date) < %s', $before)
            ->where('billed_invoice_id IS NULL')
            ->wherePrepared(
                'NOT EXISTS (SELECT 1 FROM %i AS l WHERE l.visit_id = %i.id)',
                ServiceLogTable::tableName(),
                $this->table
            )
            ->sortBy('scheduled_date', 'ASC')
            ->toSelectSql();

        return array_map(
            'intval',
            $this->db->get_col($this->db->prepare($sql, $params))
        );
    }

    /**
     * What resetting the service's schedule would replace: total is
     * every visit futurePrunable() reads with $generatedOnly off
     * (scheduled, today or later, no log, no bill, generated or
     * manual), adjusted how many of those the generator would not
     * produce as they are. That is a visit added by hand or moved
     * (origin manual), or one with its own time, duration, servicer
     * (or left unassigned), details or end date, or a jobsite override with a street (a
     * visit's only address role is its jobsite). One read.
     *
     * @return array{total: int, adjusted: int}
     */
    public function resetCounts(int $serviceId): array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COUNT(*) AS total,
                        COALESCE(SUM(CASE WHEN v.origin = %s
                                    OR v.visit_time IS NOT NULL
                                    OR v.duration_hours IS NOT NULL
                                    OR COALESCE(v.assigned_user_id, 0) > 0
                                    OR v.unassigned = 1
                                    OR COALESCE(v.details, '') <> ''
                                    OR v.end_date IS NOT NULL
                                    OR EXISTS (SELECT 1 FROM %i AS a
                                                WHERE a.owner_id = v.id
                                                  AND a.owner_type = %s
                                                  AND a.deleted_at IS NULL
                                                  AND TRIM(COALESCE(a.street, '')) <> '')
                                   THEN 1 ELSE 0 END), 0) AS adjusted
                   FROM %i AS v
                  WHERE v.service_id = %d
                    AND v.status = %s
                    AND v.scheduled_date >= %s
                    AND v.billed_invoice_id IS NULL
                    AND NOT EXISTS (SELECT 1 FROM %i AS l WHERE l.visit_id = v.id)",
                ServiceVisit::ORIGIN_MANUAL,
                AddressTable::tableName(),
                ServiceVisit::ADDRESS_OWNER_TYPE,
                $this->table,
                $serviceId,
                ServiceVisit::STATUS_SCHEDULED,
                current_time('Y-m-d'),
                ServiceLogTable::tableName()
            ),
            ARRAY_A
        );

        return [
            'total'    => (int) ($row['total'] ?? 0),
            'adjusted' => (int) ($row['adjusted'] ?? 0),
        ];
    }

    /**
     * Upcoming moved originals left with nothing to point at: rows
     * marked rescheduled, holding no log and no bill, whose whole
     * chain (the rows sharing their root: the root itself and every
     * row naming it as root_visit_id) has no row in any other status.
     * The chain's live row was removed, by stopFuture() or a delete,
     * and the original would otherwise hold its grid day for good:
     * the generator skips a day any row holds, and uniq_service_date
     * refuses a second row on it. Past rows stay as history.
     *
     * @return int[]
     */
    public function orphanedMoveIds(int $serviceId): array
    {
        $query = $this->query()
            ->filter('service_id', $serviceId)
            ->filter('status', ServiceVisit::STATUS_RESCHEDULED)
            ->wherePrepared('scheduled_date >= %s', current_time('Y-m-d'))
            ->where('billed_invoice_id IS NULL')
            ->wherePrepared(
                'NOT EXISTS (SELECT 1 FROM %i AS l WHERE l.visit_id = %i.id)',
                ServiceLogTable::tableName(),
                $this->table
            )
            ->wherePrepared(
                'NOT EXISTS (SELECT 1 FROM %i AS o WHERE o.service_id = %i.service_id'
                    . ' AND (o.id = COALESCE(%i.root_visit_id, %i.id) OR o.root_visit_id = COALESCE(%i.root_visit_id, %i.id))'
                    . ' AND o.status <> %s)',
                $this->table,
                $this->table,
                $this->table,
                $this->table,
                $this->table,
                $this->table,
                ServiceVisit::STATUS_RESCHEDULED
            );

        return array_map(
            static fn(ServiceVisit $visit): int => (int) $visit->id,
            $this->execute($query)
        );
    }

    /**
     * Hard-delete those of $ids that hold no log and no bill and still
     * carry $status, in one statement. The prune paths, reconcile()
     * and stopFuture(), collect their ids through futurePrunable() (or
     * orphanedMoveIds()) and delete through this, so a log written or
     * a field bill made on one of them between the select and the
     * delete keeps its visit, and so does a visit moved meanwhile:
     * the guards are read again in the DELETE itself. Same
     * correlation as futurePrunable(), since DELETE FROM carries no
     * alias either.
     *
     * @param int[] $ids
     * @return int rows deleted
     */
    public function deletePrunableByIds(array $ids, string $status = ServiceVisit::STATUS_SCHEDULED): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn($id) => $id > 0
        )));

        if (empty($ids)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        return $this->executeDelete(
            $this->query()
                ->where($this->db->prepare("id IN ({$placeholders})", ...$ids))
                ->filter('status', $status)
                ->where('billed_invoice_id IS NULL')
                ->wherePrepared(
                    'NOT EXISTS (SELECT 1 FROM %i AS l WHERE l.visit_id = %i.id)',
                    ServiceLogTable::tableName(),
                    $this->table
                )
        );
    }

    // -- Viewer scope (Part 5)

    /**
     * The visits a user may see, as a WHERE predicate and its
     * params in textual order. $alias qualifies the columns
     * ('' leaves them bare), so the AI's query builder can use the
     * same rule on an aliased table.
     *
     * A CRM User sees their own: visits assigned to them and every
     * visit on a service they lead. A field-only account (a
     * Servicer) sees theirs: visits whose effective assignee they
     * are, which inherits the service lead only while the visit has
     * no assignee and was not left unassigned, the rule
     * ServiceVisit::assignedUserId() reads.
     * Leads stay core, so the lead branch is for isCrmUser() alone;
     * an account moved from CRM User to Servicer can still sit on
     * jobs.assigned_to, and keeps only the visits it would be
     * handed by default.
     *
     * Managers see everything, but that is the caller's check
     * (Access::canViewAllSchedules()): this always narrows. No
     * user, no rows.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function assigneePredicate(int $userId, string $alias = ''): array
    {
        if ($userId <= 0) {
            return ['1 = 0', []];
        }

        $a      = $alias === '' ? '' : $alias . '.';
        $params = [$userId, JobTable::tableName(), $userId];

        if (Access::isCrmUser($userId)) {
            return [
                "({$a}assigned_user_id = %d"
                    . " OR {$a}service_id IN (SELECT scope_j.id FROM %i AS scope_j WHERE scope_j.assigned_to = %d))",
                $params,
            ];
        }

        return [
            "({$a}assigned_user_id = %d"
                . " OR (({$a}assigned_user_id IS NULL OR {$a}assigned_user_id = 0) AND {$a}unassigned = 0"
                . " AND {$a}service_id IN (SELECT scope_j.id FROM %i AS scope_j WHERE scope_j.assigned_to = %d)))",
            $params,
        ];
    }

    /**
     * Narrow a list's filters to the visits the user may see. A
     * manager's filters pass through untouched. The predicate is
     * prepared here and carried as one filter under SCOPE_FILTER,
     * so a second call replaces the first. Mutates and returns the
     * collection it was given.
     *
     * Repositories are shared through AbstractModel::repo(), so the
     * scope travels with the filters and is never held here.
     */
    public function scopeToAssignee(FilterCollection $filters, int $userId): FilterCollection
    {
        if (Access::canViewAllSchedules($userId)) {
            return $filters;
        }

        [$sql, $params] = self::assigneePredicate($userId);

        $fragment = $params === [] ? $sql : $this->db->prepare($sql, ...$params);

        return $filters->add(new PreparedFilter(self::SCOPE_FILTER, $fragment));
    }

    /**
     * The same scope on a builder, for the panel reads. A null user
     * is the system's read and stays unscoped, as does a manager.
     */
    private function applyAssigneeScope(QueryBuilder $query, ?int $userId): QueryBuilder
    {
        if ($userId === null || Access::canViewAllSchedules($userId)) {
            return $query;
        }

        [$sql, $params] = self::assigneePredicate($userId);

        return $params === []
            ? $query->where($sql)
            : $query->wherePrepared($sql, ...$params);
    }

    // -- Service panel

    /**
     * The most recent past visits for the service edit panel,
     * returned oldest-first so the panel reads chronologically.
     * $scopeUserId narrows them to that viewer's (Part 5); null
     * reads every visit. None while the service is in the trash.
     *
     * @return ServiceVisit[]
     */
    public function recentPast(int $serviceId, int $limit = 3, ?int $scopeUserId = null): array
    {
        $query = self::applyLiveService($this->query())
            ->filter('service_id', $serviceId)
            ->wherePrepared('scheduled_date < %s', current_time('Y-m-d'))
            ->sortBy('scheduled_date', 'DESC')
            ->limit($limit);

        $rows = $this->execute($this->applyAssigneeScope($query, $scopeUserId));

        return array_reverse($rows);
    }

    /**
     * The soonest upcoming visits (today onward, any status but
     * rescheduled) for the service edit panel. A moved original
     * stays on its old date as history, and listing it would give
     * its slot to a visit that is not happening and could push the
     * live replacement off the list; it stays under View all visits
     * and in recentPast(). A skipped visit is kept, so it can be
     * unskipped. $scopeUserId and the trash as recentPast().
     *
     * @return ServiceVisit[]
     */
    public function upcoming(int $serviceId, int $limit = 3, ?int $scopeUserId = null): array
    {
        $query = self::applyLiveService($this->query())
            ->filter('service_id', $serviceId)
            ->wherePrepared('status != %s', ServiceVisit::STATUS_RESCHEDULED)
            ->wherePrepared('scheduled_date >= %s', current_time('Y-m-d'))
            ->sortBy('scheduled_date', 'ASC')
            ->limit($limit);

        return $this->execute($this->applyAssigneeScope($query, $scopeUserId));
    }

    /**
     * Upcoming scheduled visits whose effective assignee is the
     * user, soonest first: the visit's own assignee, or the
     * service lead when the visit has none and was not left
     * unassigned. The same rule as ServiceVisit::assignedUserId(),
     * so a visit that inherits its lead is listed for that lead. A trashed service's visits
     * are no one's work. Backs the assistant's list_my_open_visits
     * tool.
     *
     * @return ServiceVisit[]
     */
    public function openAssignedTo(int $userId, int $limit = 10): array
    {
        return $this->execute(
            self::applyLiveService($this->query())
                ->wherePrepared(
                    '(assigned_user_id = %d OR ((assigned_user_id IS NULL OR assigned_user_id = 0) AND unassigned = 0'
                        . ' AND service_id IN (SELECT id FROM %i WHERE assigned_to = %d)))',
                    $userId,
                    JobTable::tableName(),
                    $userId
                )
                ->filter('status', ServiceVisit::STATUS_SCHEDULED)
                ->wherePrepared('scheduled_date >= %s', current_time('Y-m-d'))
                ->sortBy('scheduled_date', 'ASC')
                ->limit($limit)
        );
    }

    /**
     * The scheduled visits whose effective assignee is the user
     * (openAssignedTo()'s rule) and whose last day is $from or later,
     * as id => scheduled_date, nearest first (scheduled_date, then
     * id). A role change converges their reminders
     * (ServiceVisitService::reconcileRemindersFor()), loading them a
     * page at a time, with the ids of the services the user leads
     * read once (ServiceRepository::idsLedBy()). Nearest first, so a
     * pass cut off by its budget has reached the visits whose
     * reminders go out soonest, and the (scheduled_date, id) it
     * stopped at is a cursor the tick resumes after.
     *
     * Two indexed reads rather than one OR: the visits assigned to
     * the user, and the visits of the services they lead that have no
     * servicer of their own and were not left unassigned.
     * The two sets never overlap. Each carries a floor on
     * scheduled_date MAX_SPAN_DAYS before $from (a visit whose last
     * day is $from or later starts no earlier), which gives the
     * optimizer a range on idx_assigned_date or uniq_service_date;
     * without it the read went through idx_status and walked every
     * scheduled visit on the site. Only ids and dates are read, so a
     * heavy servicer's few thousand upcoming visits cost one small
     * result.
     *
     * @param int[] $ledServiceIds
     * @return array<int, string> visit id => scheduled_date
     */
    public function scheduledForAssignee(int $userId, array $ledServiceIds, string $from): array
    {
        if ($userId <= 0) {
            return [];
        }

        $floor = self::spanFloor($from);

        $rows = $this->scheduledFrom(
            $this->query()->filter('assigned_user_id', $userId),
            $from,
            $floor
        );

        $ledServiceIds = array_values(array_unique(array_filter(
            array_map('intval', $ledServiceIds),
            static fn(int $id): bool => $id > 0
        )));

        foreach (array_chunk($ledServiceIds, 200) as $chunk) {
            $rows = array_merge($rows, $this->scheduledFrom(
                $this->query()
                    ->wherePrepared(
                        'service_id IN (' . implode(', ', array_fill(0, count($chunk), '%d')) . ')',
                        ...$chunk
                    )
                    ->where('(assigned_user_id IS NULL OR assigned_user_id = 0)')
                    ->filter('unassigned', 0),
                $from,
                $floor
            ));
        }

        usort($rows, static fn(array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        $visits = [];
        foreach ($rows as [$id, $date]) {
            $visits[$id] = $date;
        }

        return $visits;
    }

    /**
     * scheduledForAssignee()'s shared half: the scheduled visits of
     * $query whose last day is $from or later, as [id, scheduled_date]
     * pairs. A trashed service's visits are left out: their reminders
     * were retired with the trash, and the restore brings them back.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function scheduledFrom(QueryBuilder $query, string $from, string $floor): array
    {
        [$sql, $params] = self::applyLiveService($query)
            ->select('id, scheduled_date')
            ->filter('status', ServiceVisit::STATUS_SCHEDULED)
            ->wherePrepared('scheduled_date >= %s', $floor)
            ->wherePrepared('COALESCE(end_date, scheduled_date) >= %s', $from)
            ->toSelectSql();

        $rows = $this->db->get_results($this->db->prepare($sql, $params), ARRAY_N);

        return array_map(
            static fn(array $row): array => [(int) $row[0], (string) $row[1]],
            is_array($rows) ? $rows : []
        );
    }

    /**
     * The visit created to replace this one, or null when it was
     * never rescheduled. A reschedule marks the original and points
     * the new row back at it. A visit moved back onto its own day
     * and then moved again has two such rows, the first one's move
     * undone, so the newest is the one that stands.
     */
    public function findReplacement(int $visitId): ?ServiceVisit
    {
        $rows = $this->execute(
            $this->query()
                ->filter('rescheduled_from', $visitId)
                ->excludeDeleted()
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof ServiceVisit ? $rows[0] : null;
    }

    /**
     * A moved visit's original still on $date, of the same chain
     * (calendarRootId()), or null: the row a move back onto that day
     * puts on the schedule again (ServiceVisitService::moveBack()),
     * since uniq_service_date leaves no room for a new one there.
     */
    public function movedFromDay(int $serviceId, string $date, int $rootId, int $excludeId): ?ServiceVisit
    {
        foreach ($this->occupying($serviceId, $date, $date, [$excludeId]) as $row) {
            if ($row->isRescheduled()
                && (string) $row->scheduled_date === $date
                && $row->calendarRootId() === $rootId
            ) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Every visit of the service, any status, or none while it is
     * in the trash. $scopeUserId as recentPast(): the panel's "View
     * all visits" count passes the viewer, provisioning counts them
     * all.
     */
    public function countByService(int $serviceId, ?int $scopeUserId = null): int
    {
        return $this->executeCount(
            $this->applyAssigneeScope(
                self::applyLiveService($this->query())->filter('service_id', $serviceId),
                $scopeUserId
            )
        );
    }

    // -- Origin and root backfill (1.1.0)

    /**
     * Point every rescheduled visit at the first visit of its chain.
     * A replacement first takes the visit it replaced; then each
     * pass copies the parent's root down one hop, until a pass
     * changes nothing. The self-join UPDATE is allowed in MySQL and
     * MariaDB. A visit whose root is already set is left alone, so a
     * second run changes nothing.
     *
     * The inequality keeps the affected count to rows that moved,
     * even on a connection that reports matched rows.
     *
     * Throws on a failed statement, so the upgrade step is recorded
     * and retried rather than stamped done.
     *
     * @return int Rows changed
     */
    public function backfillRootIds(): int
    {
        $total = $this->affected($this->db->query($this->db->prepare(
            'UPDATE %i
                SET root_visit_id = rescheduled_from,
                    updated_at = updated_at
              WHERE rescheduled_from IS NOT NULL
                AND root_visit_id IS NULL',
            $this->table
        )), 'root backfill');

        for ($pass = 0; $pass < self::ROOT_BACKFILL_PASSES; $pass++) {
            $moved = $this->affected($this->db->query($this->db->prepare(
                'UPDATE %i AS v
                 INNER JOIN %i AS p ON p.id = v.root_visit_id
                    SET v.root_visit_id = p.root_visit_id,
                        v.updated_at = v.updated_at
                  WHERE p.root_visit_id IS NOT NULL
                    AND v.root_visit_id <> p.root_visit_id',
                $this->table,
                $this->table
            )), 'root hop');

            if ($moved === 0) {
                break;
            }
            $total += $moved;
        }

        return $total;
    }

    /**
     * Mark manual the generated visits that cannot be the
     * generator's: every reschedule replacement, and every visit of
     * a service with no cadence (no frequency, as needed, a custom
     * frequency with no interval, or the empty value an ENUM stores
     * for a bad write), the same test as Service::isRecurring(). The
     * off-grid visits of a recurring service are the per-service
     * pass, CrmUpgradeSteps::backfillVisitOrigin().
     *
     * @return int Rows changed
     */
    public function backfillManualOrigin(): int
    {
        $moved = $this->affected($this->db->query($this->db->prepare(
            'UPDATE %i
                SET origin = %s,
                    updated_at = updated_at
              WHERE rescheduled_from IS NOT NULL
                AND origin = %s',
            $this->table,
            ServiceVisit::ORIGIN_MANUAL,
            ServiceVisit::ORIGIN_GENERATED
        )), 'replacement origin');

        $moved += $this->affected($this->db->query($this->db->prepare(
            'UPDATE %i AS v
             INNER JOIN %i AS j ON j.id = v.service_id
                SET v.origin = %s,
                    v.updated_at = v.updated_at
              WHERE v.origin = %s
                AND (j.frequency IS NULL
                     OR j.frequency = %s
                     OR j.frequency = %s
                     OR (j.frequency = %s
                         AND (j.custom_interval_days IS NULL OR j.custom_interval_days < 1)))',
            $this->table,
            JobTable::tableName(),
            ServiceVisit::ORIGIN_MANUAL,
            ServiceVisit::ORIGIN_GENERATED,
            '',
            'as_needed',
            'custom'
        )), 'non-recurring origin');

        return $moved;
    }

    /**
     * Services holding at least one generated visit: the ones the
     * per-service grid pass has to walk.
     *
     * @return int[]
     */
    public function serviceIdsWithGeneratedVisits(): array
    {
        [$sql, $params] = $this->query()
            ->select('DISTINCT service_id')
            ->filter('origin', ServiceVisit::ORIGIN_GENERATED)
            ->sortBy('service_id', 'ASC')
            ->toSelectSql();

        return array_map(
            'intval',
            $this->db->get_col($this->db->prepare($sql, $params))
        );
    }

    /**
     * The service's generated visits, any status, as id => date,
     * earliest first.
     *
     * @return array<int, string>
     */
    public function generatedDatesForService(int $serviceId): array
    {
        [$sql, $params] = $this->query()
            ->select('id, scheduled_date')
            ->filter('service_id', $serviceId)
            ->filter('origin', ServiceVisit::ORIGIN_GENERATED)
            ->sortBy('scheduled_date', 'ASC')
            ->toSelectSql();

        $rows = $this->db->get_results($this->db->prepare($sql, $params), ARRAY_A);

        $dates = [];
        foreach ($rows ?: [] as $row) {
            $dates[(int) $row['id']] = (string) $row['scheduled_date'];
        }

        return $dates;
    }

    /**
     * The date of the service's earliest-created generated visit
     * with an id below $beforeId that is still scheduled on or
     * after $today, or null when there is none. The 1.1.0 origin
     * backfill reads it to find the client's grid beside a grid a
     * hand-added visit re-phased (CrmUpgradeSteps::originalGrid()).
     */
    public function earliestCreatedUpcomingBefore(int $serviceId, int $beforeId, string $today): ?string
    {
        [$sql, $params] = $this->query()
            ->select('scheduled_date')
            ->filter('service_id', $serviceId)
            ->filter('origin', ServiceVisit::ORIGIN_GENERATED)
            ->filter('status', ServiceVisit::STATUS_SCHEDULED)
            ->wherePrepared('id < %d', $beforeId)
            ->wherePrepared('scheduled_date >= %s', $today)
            ->sortBy('id', 'ASC')
            ->limit(1)
            ->toSelectSql();

        $date = $this->db->get_var($this->db->prepare($sql, $params));

        return $date === null ? null : (string) $date;
    }

    /**
     * Mark the given visits manual. One caller, the 1.1.0 origin
     * backfill: a failed UPDATE throws through affected(), so the
     * step is recorded and retried rather than stamped done with
     * off-grid visits still generated.
     *
     * @param int[] $ids
     * @return int Rows changed
     * @throws \RuntimeException When the UPDATE fails
     */
    public function markManual(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn($id) => $id > 0
        )));

        if (empty($ids)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        return $this->affected($this->db->query($this->db->prepare(
            "UPDATE %i
                SET origin = %s,
                    updated_at = updated_at
              WHERE origin = %s
                AND id IN ({$placeholders})",
            $this->table,
            ServiceVisit::ORIGIN_MANUAL,
            ServiceVisit::ORIGIN_GENERATED,
            ...$ids
        )), 'manual origin');
    }

    /**
     * The affected-row count of a backfill statement. A failed one
     * throws with the database's error, so the upgrade step that ran
     * it is recorded and retried.
     */
    private function affected(int|bool $result, string $what): int
    {
        if ($result === false) {
            throw new \RuntimeException(
                'Service visit ' . $what . ' failed: ' . $this->db->last_error
            );
        }

        return (int) $result;
    }

    // -- Metered billing

    /**
     * Visits a metered plan bill can charge for: completed, not
     * yet stamped onto an invoice, on or before the period end.
     * The date is a ceiling, not a window, so work marked late
     * lands on the next bill instead of being lost.
     *
     * @return ServiceVisit[]
     */
    public function billableCompleted(int $serviceId, string $periodEnd): array
    {
        return $this->execute(
            $this->query()
                ->filter('service_id', $serviceId)
                ->filter('status', ServiceVisit::STATUS_COMPLETED)
                ->where('billed_invoice_id IS NULL')
                ->where($this->db->prepare('scheduled_date <= %s', $periodEnd))
                ->sortBy('scheduled_date', 'ASC')
        );
    }

    /**
     * Stamp a set of visits with the invoice that billed them. A visit
     * already stamped keeps its stamp: two bills for one visit are a
     * clash for the caller to report, not a stamp to overwrite.
     *
     * @param int[] $visitIds
     * @return int rows updated
     */
    public function stampBilled(array $visitIds, int $invoiceId): int
    {
        $visitIds = array_values(array_unique(array_filter(
            array_map('intval', $visitIds),
            static fn($id) => $id > 0
        )));

        if (empty($visitIds) || $invoiceId <= 0) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($visitIds), '%d'));

        return $this->executeUpdate(
            $this->query()
                ->where($this->db->prepare("id IN ({$placeholders})", ...$visitIds))
                ->where('billed_invoice_id IS NULL'),
            ['billed_invoice_id' => $invoiceId]
        );
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['skip_reason'],
            dateFields: ['scheduled_date', 'created_at'],
            defaultSortField: 'scheduled_date',
        );
    }

    /**
     * The earliest start day a visit reaching $date (Y-m-d) can
     * have: MAX_SPAN_DAYS - 1 days before it. A floor on
     * scheduled_date that gives a per-service read a range on
     * uniq_service_date instead of the service's whole history.
     */
    private static function spanFloor(string $date): string
    {
        return gmdate('Y-m-d', strtotime($date . ' -' . (ServiceVisit::MAX_SPAN_DAYS - 1) . ' days'));
    }
}
