<?php
// src/Service/RoleChangeReminders.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\JobTaskRepository;
use TSSG\Works\Crm\Repository\ProjectRepository;
use TSSG\Works\Service\ScheduleReconciler;

/**
 * The CRM's half of a role change (CrmApp::settleRoleChange(),
 * driven by RoleInstaller::settleUser()): converge the reminders
 * the CRM addresses to the account, the project and task reminders
 * it gets as a lead first (settleJobReminders()), then its visits'
 * and its services' (ServiceVisitService::reconcileRemindersFor(),
 * on a build that carries it). A walk returns the cursor $deadline
 * cut it off at, [phase, id], which the tick hands back to resume,
 * and null once everything is reached (CALENDAR.md Parts 12 and
 * 13).
 */
final class RoleChangeReminders
{
    /**
     * The first element of a cursor that stopped in the projects
     * the account leads, or in the tasks of the jobs it leads; a
     * visit walk's cursor holds a date there, or ''.
     */
    private const PHASE_PROJECTS = 'projects';
    private const PHASE_TASKS    = 'tasks';

    /** Projects or tasks reconciled per page, as visits are. */
    private const JOB_PAGE = 200;

    /**
     * @param array{0: string, 1: int}|null $after
     * @return array{0: string, 1: int}|null
     */
    public static function settle(int $userId, float $deadline, ?array $after): ?array
    {
        if ($after === null || in_array($after[0], [self::PHASE_PROJECTS, self::PHASE_TASKS], true)) {
            $reached = self::settleJobReminders($userId, $deadline, $after);

            if ($reached !== null) {
                return $reached;
            }

            $after = null;
        }

        if (!class_exists(ServiceVisitService::class)) {
            return null;
        }

        return ServiceVisitService::reconcileRemindersFor($userId, $deadline, $after);
    }

    /**
     * Converge the reminders the account gets as a lead: the
     * project-reminder and project-due notices of the projects it
     * leads, and the task-due reminder of every task on a job it
     * leads. Each is queued only while its lead is a Works User
     * (Project::desiredSchedules(), JobTask::resolveTaskAdmin()), so
     * a lead moved to Servicer has them cancelled here, stamped as
     * the reconciler's own cancels are, and a role given back revives
     * them. The gates (JobService::stillScheduled(),
     * TaskService::stillIncomplete()) only refuse a send, so without
     * this walk they came back only when each project or task was
     * saved again.
     *
     * Projects, then tasks, a page at a time by id, resuming after
     * $after when it names one of the two. Returns the cursor
     * $deadline cut the walk off at, or null once both are done.
     *
     * @param array{0: string, 1: int}|null $after
     * @return array{0: string, 1: int}|null
     */
    private static function settleJobReminders(int $userId, float $deadline, ?array $after): ?array
    {
        $today = current_time('Y-m-d');
        [$phase, $lastId] = $after ?? [self::PHASE_PROJECTS, 0];

        if ($phase === self::PHASE_PROJECTS) {
            $projects = new ProjectRepository();
            $reached  = self::reconcilePages(
                static fn(int $from): array => $projects->findRemindingLedBy($userId, $today, $from, self::JOB_PAGE),
                (int) $lastId,
                $deadline
            );

            if ($reached !== null) {
                return [self::PHASE_PROJECTS, $reached];
            }

            $lastId = 0;
        }

        $tasks   = new JobTaskRepository();
        $reached = self::reconcilePages(
            static fn(int $from): array => $tasks->findRemindingLedBy($userId, $today, $from, self::JOB_PAGE),
            (int) $lastId,
            $deadline
        );

        return $reached === null ? null : [self::PHASE_TASKS, $reached];
    }

    /**
     * Reconcile what $page returns after each id it reached, until a
     * page comes back short. Returns the last id reconciled when
     * $deadline passed first, or null once the pages ran out.
     *
     * @param callable(int): array $page records after an id, by id
     */
    private static function reconcilePages(callable $page, int $lastId, float $deadline): ?int
    {
        do {
            if (microtime(true) >= $deadline) {
                return $lastId;
            }

            $records = $page($lastId);

            if ($records !== []) {
                ScheduleReconciler::reconcileMany($records);
                $lastId = (int) $records[count($records) - 1]->id;
            }
        } while (count($records) === self::JOB_PAGE);

        return null;
    }
}
