<?php
// src/Upgrade/CrmUpgradeSteps.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Upgrade;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Crm\CrmApp;
use TSSG\Works\Crm\Database\Tables\ServiceLogTable;
use TSSG\Works\Crm\Database\Tables\ServiceVisitTable;
use TSSG\Works\Crm\Database\Tables\SurveyResponseTable;
use TSSG\Works\Crm\Database\Tables\TestimonialTable;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Repository\MeetingRepository;
use TSSG\Works\Crm\Repository\ServiceRepository;
use TSSG\Works\Crm\Repository\ServiceVisitRepository;
use TSSG\Works\Crm\Service\ServiceBillingService;
use TSSG\Works\Crm\Service\ServiceVisitService;
use TSSG\Works\Database\Tables\ActivityLogTable;
use TSSG\Works\Database\Tables\CalendarEntryTable;
use TSSG\Works\Database\Tables\CalendarSequenceTable;
use TSSG\Works\Database\Tables\FilesTable;
use TSSG\Works\Database\Tables\MessageLogTable;
use TSSG\Works\Database\Tables\MessageQueueTable;
use TSSG\Works\Service\CalendarReconciler;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;

/**
 * The CRM's upgrade steps, for changes dbDelta cannot express:
 * CrmApp::upgradeSteps() lists them by version and UpgradeRunner
 * runs each once, in order, between the stored and the running
 * version, after its own steps for that version. Every step is
 * idempotent, since a failed pass retries from the start, and one
 * that needs a class the free build lacks owes itself to the runner
 * (UpgradeRunner::owe()) and returns, to run again on every later
 * pass until a build that carries the class settles it. The 1.1.0
 * and 1.1.3 steps ran in UpgradeRunner itself until the CRM became
 * an app; the runner keeps its own. The 2.0.0 steps are the
 * namespace move's and the app grant's (MIGRATION.md, Step 5).
 */
final class CrmUpgradeSteps
{
    /**
     * Where a CRM class name is stored as text, table class and
     * column: the polymorphic columns of core's tables, the queue's
     * gate class, and the two source_type columns of the CRM's own
     * that hold a full class name beside their short keys.
     */
    private const STORED_CLASS_COLUMNS = [
        [ActivityLogTable::class, 'loggable_type'],
        [FilesTable::class, 'attachable_type'],
        [MessageQueueTable::class, 'subject_model'],
        [MessageQueueTable::class, 'recipient_model'],
        [MessageQueueTable::class, 'gate_class'],
        [MessageLogTable::class, 'recipient_model'],
        [CalendarEntryTable::class, 'subject_model'],
        [CalendarSequenceTable::class, 'subject_model'],
        [SurveyResponseTable::class, 'source_type'],
        [TestimonialTable::class, 'source_type'],
    ];

    /** The directories whose classes 1.x stored by name, relative to the CRM's src/. */
    private const STORED_CLASS_DIRS = ['Model', 'Service', 'Triggers'];

    /** The namespace the moved classes left; the CRM's own follows it. */
    private const OLD_NAMESPACE = 'TSSG\\Works\\';

    // -- 1.1.0

    /**
     * 1.1.0: every rescheduled visit names the first visit of its
     * chain, so a moved visit keeps its calendar UID without a walk
     * back through rescheduled_from.
     */
    public static function backfillVisitRoots(): void
    {
        (new ServiceVisitRepository())->backfillRootIds();
    }

    /**
     * 1.1.0: reschedule replacements and the visits of as-needed
     * services become manual in one pass; then a pass per recurring
     * service marks manual the generated visits off the grid its
     * visits were laid on (originalGrid()). Both need only classes
     * the free build carries, so a site that crosses 1.1.0 on free
     * has its origins when it returns to Pro. A visit added by hand
     * that fell on the grid cannot be told apart and stays
     * generated. A second run finds every generated visit on its
     * grid and changes nothing.
     */
    public static function backfillVisitOrigin(): void
    {
        $repo = new ServiceVisitRepository();
        $repo->backfillManualOrigin();

        foreach ($repo->serviceIdsWithGeneratedVisits() as $serviceId) {
            $service = Service::find($serviceId);
            if (!$service instanceof Service || !$service->isRecurring()) {
                continue;
            }

            $dates = $repo->generatedDatesForService($serviceId);
            if (empty($dates)) {
                continue;
            }

            $grid = self::originalGrid($service, $dates, $repo);

            $repo->markManual(array_keys(array_filter(
                $dates,
                static fn(string $date): bool => !isset($grid[$date])
            )));
        }
    }

    /**
     * The dates of $dates on the grid 1.0.11 laid them on. 1.0.11
     * phased the grid on the earliest visit of any origin, else on
     * the start date, so a visit added by hand before the first
     * generated one re-phased the cadence around itself (E2), and
     * every daily run from then on extended the re-phased grid
     * alone: the hand-add's grid keeps growing while the client's
     * stops at the horizon it had that day. The earliest visit is
     * therefore not the anchor to trust, and nor is the larger grid
     * once a period has passed.
     *
     * Creation order tells them apart. When the earliest visit was
     * created after another of the service's visits (a higher id),
     * it was added by hand ahead of a grid already laid, and the
     * client's grid is the one the earliest-created visit still
     * scheduled from today on sits on; that decides, whatever the
     * counts.
     *
     * Otherwise, or when no such visit is left (1.0.11 had already
     * pruned the client's future, or the client's grid has fully
     * passed), counts decide. Of the start date, the earliest visit
     * on or after it and the earliest visit, the one whose grid
     * holds the most of the visits wins, and the start date takes a
     * tie, since it is where the generator first laid the client's
     * grid.
     *
     * Those three are tried first, in that order, so a tie still goes
     * to the start date. They need not include the client's phase:
     * a start moved off the grid and a second grid re-phased by a
     * hand-added earlier visit leave it out of all three. So every
     * other phase the dates hold is tried as well: the earliest date
     * no grid tried so far holds anchors the next, until every date
     * is on one. That is one walk per distinct phase, for any
     * frequency, and a month-end drift that moves a monthly phase
     * counts as its own. (Bucketing the dates by their remainder
     * would not do: a quarterly and an annual phase that share a
     * day of the month land in one bucket.)
     *
     * @param array<int, string> $byId visit id => Y-m-d, ascending by date
     * @return array<string, true>
     */
    private static function originalGrid(Service $service, array $byId, ServiceVisitRepository $repo): array
    {
        $dates   = array_values($byId);
        $firstId = (int) array_key_first($byId);

        if ($firstId > min(array_keys($byId))) {
            $anchor = $repo->earliestCreatedUpcomingBefore(
                (int) $service->id,
                $firstId,
                current_time('Y-m-d')
            );

            if ($anchor !== null) {
                return $service->gridDatesAmong($anchor, $dates);
            }
        }

        $start      = (string) ($service->start_date ?? '');
        $candidates = [];

        if ($start !== '') {
            $candidates[] = $start;

            foreach ($dates as $date) {
                if ($date >= $start) {
                    $candidates[] = $date;
                    break;
                }
            }
        }

        $candidates[] = $dates[0];

        $best    = [];
        $covered = [];
        $tried   = [];

        $try = static function (string $anchor) use ($service, $dates, &$best, &$covered, &$tried): void {
            if (isset($tried[$anchor])) {
                return;
            }
            $tried[$anchor] = true;

            $grid = $service->gridDatesAmong($anchor, $dates);
            if (count($grid) > count($best)) {
                $best = $grid;
            }

            $covered += $grid;
        };

        foreach ($candidates as $anchor) {
            $try($anchor);
        }

        foreach ($dates as $date) {
            if (!isset($covered[$date])) {
                $try($date);

                // A walk that somehow misses its own anchor still
                // moves the loop on.
                $covered[$date] = true;
            }
        }

        return $best;
    }

    /**
     * 1.1.0: idx_assigned left the visit schema as the left prefix
     * of idx_assigned_date, and dbDelta never drops an index.
     */
    public static function dropVisitAssignedIndex(): void
    {
        ServiceVisitTable::dropIndexIfExists('idx_assigned');
    }

    /**
     * 1.1.0: idx_job_date replaced idx_job on service logs, which
     * was its left prefix. The old index carries the job foreign key
     * until the new one is there, so it goes only once dbDelta has
     * added idx_job_date; a pass that finds it missing leaves idx_job
     * for the next pass rather than fail the drop.
     */
    public static function dropServiceLogJobIndex(): void
    {
        if (ServiceLogTable::hasIndex('idx_job_date')) {
            ServiceLogTable::dropIndexIfExists('idx_job');
        }
    }

    /**
     * 1.1.0: meetings had no owner before host_user_id. An existing
     * one takes its job's lead, or stays NULL.
     */
    public static function backfillMeetingHosts(): void
    {
        (new MeetingRepository())->backfillHostsFromJobLead();
    }

    /**
     * 1.1.0: completing a service never ended its stream before, so
     * a completed service kept its future visits and the daily run
     * kept adding more. Each one now ends as completing it does:
     * future visits with no log go, logged ones stay.
     * findByStatus() reads every job type, so projects are skipped.
     *
     * The visit engine is not in the free build, so there the step
     * is owed until Pro runs it. The services cannot change on free
     * meanwhile (it has no service editor or generator), and a visit
     * that has passed by then simply stays as history. A site with
     * no completed service (every fresh install) has nothing to
     * stop, so the step settles on any build rather than leaving
     * itself owed for good.
     */
    public static function stopCompletedServices(): void
    {
        $services = array_filter(
            (new ServiceRepository())->findByStatus(Service::STATUS_COMPLETE),
            static fn($job): bool => $job instanceof Service
        );

        if ($services === []) {
            UpgradeRunner::settle(__METHOD__);
            return;
        }

        if (!class_exists(ServiceVisitService::class)) {
            UpgradeRunner::owe(__METHOD__);
            return;
        }

        foreach ($services as $service) {
            ServiceVisitService::stopFuture($service);
        }

        UpgradeRunner::settle(__METHOD__);
    }

    /**
     * 1.1.0: bring every service still running up to what the
     * update fixes, on the state 1.0.11 left behind, rather than only
     * on the next change someone makes:
     *
     * - A moved visit's original whose replacement 1.0.11 pruned off
     *   a new cadence (E1) still holds its grid day, so the generator
     *   skipped it and the day stayed empty. clearOrphanedMoves()
     *   frees it, and the generator refills it now.
     * - Reminders 1.0.11 queued stayed addressed to whoever was the
     *   client, contact or lead when they were queued (E8).
     *   reconcileVisitReminders() re-addresses them.
     * - 1.0.11 generated visits for a draft service (one with no
     *   client yet), which 1.1.0 never does (generationHorizon()), so
     *   a draft is reconciled instead: its cadence is empty, so its
     *   generated, log-less, unbilled future visits go with their
     *   reminders and calendar rows, and the reminder pass covers
     *   whatever the prune keeps.
     *
     * Each writes only on a change, so a retried pass is safe. The
     * calendar rows are left to the rebuild queued next. Owed on the
     * free build, which has no visit engine; settled on a site with
     * no live service.
     */
    public static function convergeLiveServices(): void
    {
        $services = array_filter(
            (new ServiceRepository())->findNotComplete(),
            static fn($job): bool => $job instanceof Service
        );

        if ($services === []) {
            UpgradeRunner::settle(__METHOD__);
            return;
        }

        if (!class_exists(ServiceVisitService::class)) {
            UpgradeRunner::owe(__METHOD__);
            return;
        }

        foreach ($services as $service) {
            if ($service->isDraft()) {
                ServiceVisitService::clearOrphanedMoves($service);
                ServiceVisitService::reconcile($service);
            } elseif (ServiceVisitService::clearOrphanedMoves($service) > 0) {
                ServiceVisitService::generateThrough($service);
            }

            ServiceVisitService::reconcileVisitReminders($service);
        }

        UpgradeRunner::settle(__METHOD__);
    }

    // -- 1.1.3

    /**
     * 1.1.3: a service's status is its billing, but until now the
     * daily StartScheduledJobs also set a service active once its
     * start date came, so a service never billed read active, and one
     * whose billing was stopped flipped back the next day. Every
     * service not in the trash takes what its billing says: active
     * while its source invoice recurs, inactive otherwise. Writes
     * only a change, so a retried pass is safe. Owed on the free
     * build, which has no service billing; settled on a site with no
     * service.
     */
    public static function convergeServiceBilling(): void
    {
        $services = array_filter(
            (new ServiceRepository())->findNotComplete(),
            static fn($job): bool => $job instanceof Service && !$job->isDraft()
        );

        if ($services === []) {
            UpgradeRunner::settle(__METHOD__);
            return;
        }

        if (!class_exists(ServiceBillingService::class)) {
            UpgradeRunner::owe(__METHOD__);
            return;
        }

        foreach ($services as $service) {
            $source  = ServiceBillingService::sourceFor($service);
            $billing = $source && !$source->isDeleted() && $source->isRecurring();
            $status  = $billing ? Service::STATUS_ACTIVE : Service::STATUS_INACTIVE;

            if ($service->status !== $status) {
                $service->status = $status;
                $service->save();
            }
        }

        UpgradeRunner::settle(__METHOD__);
    }

    // -- 2.0.0

    /**
     * 2.0.0: every holder of the field tier gets the CRM's grant
     * (ROLES.md, Upgrade), so nobody loses a page they could open
     * in 1.x. A WordPress administrator holds every grant through
     * the user_has_cap backstop and is left alone. A user who
     * holds the grant is skipped, so a second run writes nothing.
     */
    public static function backfillAppGrant(): void
    {
        foreach (get_users(['capability' => Access::CAP_FIELD]) as $user) {
            if (!empty($user->caps[CrmApp::GRANT]) || user_can($user, 'manage_options')) {
                continue;
            }

            $user->add_cap(CrmApp::GRANT);
        }
    }

    /**
     * 2.0.0: the namespace move left the CRM's class names stored
     * as text (MIGRATION.md, Step 5): TSSG\Works\Model\Invoice and
     * the rest in STORED_CLASS_COLUMNS, and in the calendar's retry
     * map and rebuild jobs. One UPDATE per column, bounded to the
     * names the CRM's tree carries (movedNames()), so a core class
     * under TSSG\Works\Model\ is never touched; IGNORE, since the
     * queue's dedup key and the calendar's subject key include the
     * column and a row written under the new name in the gap would
     * otherwise abort the step. A second run matches nothing.
     */
    public static function rewriteStoredClassNames(): void
    {
        global $wpdb;

        $names = self::movedNames();

        if ($names === []) {
            return;
        }

        $old   = array_keys($names);
        $start = strlen(self::OLD_NAMESPACE) + 1;

        foreach (self::STORED_CLASS_COLUMNS as [$table, $column]) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an upgrade pass over polymorphic columns, prepared and bounded
            $wpdb->query($wpdb->prepare(
                'UPDATE IGNORE %i SET %i = CONCAT(%s, SUBSTRING(%i, %d)) WHERE %i IN ('
                    . implode(', ', array_fill(0, count($old), '%s')) . ')',
                $table::tableName(),
                $column,
                CrmApp::NAMESPACE,
                $column,
                $start,
                $column,
                ...$old
            ));
        }

        self::rewriteCalendarOptions($names);
    }

    /**
     * The classes the move renamed, old name => new name: every
     * class file under the CRM's STORED_CLASS_DIRS, which 1.x held
     * at the same path under core's namespace. A name a core class
     * still answers to is left out, so the rewrite can never take
     * one of core's.
     *
     * @return array<string, string>
     */
    private static function movedNames(): array
    {
        $names = [];

        foreach (self::STORED_CLASS_DIRS as $dir) {
            foreach (glob(CrmApp::dir() . 'src/' . $dir . '/*.php') ?: [] as $file) {
                $short = basename($file, '.php');
                $old   = self::OLD_NAMESPACE . $dir . '\\' . $short;

                if (!class_exists($old)) {
                    $names[$old] = CrmApp::NAMESPACE . $dir . '\\' . $short;
                }
            }
        }

        return $names;
    }

    /**
     * The calendar's retry map (keys of <class>#<id>) and rebuild
     * jobs (each a model) under the reconciler's own lock, since the
     * tick may be draining them; a busy lock is logged and the pass
     * goes on, the entries left dropping as unknown subjects, which
     * the next full rebuild makes good.
     *
     * @param array<string, string> $names old => new
     */
    private static function rewriteCalendarOptions(array $names): void
    {
        if (!Lock::acquire(CalendarReconciler::RETRY_LOCK, 10, 5)) {
            Log::debug('[CrmUpgradeSteps] calendar retry lock busy; its class names are left as they were');
            return;
        }

        try {
            $retry = get_option(CalendarReconciler::RETRY_OPTION);

            if (is_array($retry)) {
                $map = [];

                foreach ($retry as $key => $stamp) {
                    [$class, $id] = array_pad(explode('#', (string) $key, 2), 2, '');

                    $map[($names[$class] ?? $class) . '#' . $id] = $stamp;
                }

                if ($map !== $retry) {
                    update_option(CalendarReconciler::RETRY_OPTION, $map, false);
                }
            }

            $jobs = get_option(CalendarReconciler::REBUILD_OPTION);

            if (is_array($jobs)) {
                $changed = false;

                foreach ($jobs as $index => $job) {
                    $model = is_array($job) ? (string) ($job['model'] ?? '') : '';

                    if (isset($names[$model])) {
                        $jobs[$index]['model'] = $names[$model];
                        $changed               = true;
                    }
                }

                if ($changed) {
                    update_option(CalendarReconciler::REBUILD_OPTION, $jobs, false);
                }
            }
        } finally {
            Lock::release(CalendarReconciler::RETRY_LOCK);
        }
    }
}
