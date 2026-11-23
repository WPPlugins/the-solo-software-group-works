<?php
// src/Model/JobTask.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\Traits\HasCompletion;
use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Crm\Repository\JobTaskRepository;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Crm\Service\TaskService;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;

/**
 * Job task -- checklist item belonging to any job type.
 *
 * AJAX-driven add/edit/delete/reorder/toggle. Extends
 * HasCompletion with completed_by tracking.
 *
 * Calendar: an all-day row on the due date, shown to the job's
 * lead. It never blocks time. A task with no due date, or a
 * trashed one, declares nothing.
 */
class JobTask extends AbstractModel implements HasScheduledMessages, HasCalendarEntries
{
    use HasCompletion;
    use SchedulesMessages;
    use DeclaresCalendarEntries;
    use IsOrderedChild;

    protected static string $uploadDir = 'job-tasks';

    /** Per-instance cache of the job calendarEntries() reads. */
    private ?AbstractJob $calendarJobCache = null;
    private int $calendarJobId = 0;

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'description', 'due_date', 'remind',
            'remind_days', 'completed_notes'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'title'           => 'text',
            'description'     => 'plaintext',
            'due_date'        => 'date',
            'remind'          => 'bool',
            'remind_days'     => 'positive_int',
            'completed_notes' => 'plaintext',
            'completed_by'    => 'fk',
            'sort_order'      => 'count',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'           => ['max_length' => 255],
            'description'     => ['max_length' => 5000],
            'due_date'        => ['date' => true, 'date_message' => 'Please enter a valid due date.'],
            'completed_notes' => ['max_length' => 10000],
        ];
    }

    // -- Always real records, never drafts

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Display

    /**
     * Short label for undo banners and response payloads.
     */
    public function displayLabel(): string
    {
        $title = trim((string) ($this->title ?? ''));
        return $title !== '' ? $title : 'New Task';
    }

    public function notesPreview(int $length = 60): string
    {
        return $this->truncateText(
            (string) ($this->completed_notes ?? ''),
            $length
        );
    }

    public function wasSentToClient(): bool
    {
        return $this->notified_at !== null;
    }

    /**
     * Whether the task, or the job it belongs to, is in the trash.
     * Nothing completes, reopens or sends such a task: the person who
     * put it there took it off the job, and the assistant and a posted
     * task id both reached it (security pass 5, R8a F9).
     */
    public function inTrash(): bool
    {
        if ($this->isDeleted()) {
            return true;
        }

        $job = Project::find((int) $this->job_id) ?? Service::find((int) $this->job_id);

        return !$job || $job->isDeleted();
    }

    // -- Completion (extends HasCompletion with completed_by)

    public function toggleComplete(): void
    {
        if ($this->isCompleted()) {
            $this->reopen();
            $this->completed_by = null;
        } else {
            $this->markComplete();
            $this->completed_by = get_current_user_id() ?: null;
        }
    }

    // -- HasScheduledMessages

    public function desiredSchedules(): array
    {
        if ($this->is_completed) {
            return [];
        }

        if (!$this->remind || !$this->remind_days
            || !$this->due_date
        ) {
            return [];
        }

        $admin = $this->resolveTaskAdmin();
        if (!$admin) {
            return [];
        }

        $when = gmdate(
            'Y-m-d 09:00:00',
            strtotime(
                '-' . (int) $this->remind_days . ' days',
                strtotime((string) $this->due_date)
            )
        );

        if (strtotime($when) < time()) {
            return [];
        }

        return [[
            'slug'          => 'task-due',
            'scheduled_for' => $when,
            'context'       => [
                'task_id' => (int) $this->id,
                'job_id'  => (int) $this->job_id,
            ],
            'recipient'     => $admin,
            'gate'          => [TaskService::class, 'stillIncomplete'],
        ]];
    }

    public function defaultRecipient(): ?object
    {
        return $this->resolveTaskAdmin();
    }

    /**
     * Resolve the admin recipient. The job's assigned_to
     * (WP user id) is the task owner, while they are a CRM User:
     * a lead moved to Servicer, or out of the CRM, keeps the
     * jobs.assigned_to value but cannot open the job the reminder
     * links to, so the task has no lead to remind (no fallback to
     * another admin). TaskService::stillIncomplete() refuses a row
     * queued before the change.
     */
    private function resolveTaskAdmin(): ?object
    {
        if (!$this->job_id) {
            return null;
        }

        $job = AbstractJob::resolveById((int) $this->job_id);
        if (!$job || !$job->assigned_to || !Access::isCrmUser((int) $job->assigned_to)) {
            return null;
        }

        $admin = get_user_by('id', (int) $job->assigned_to);
        return $admin ?: null;
    }
    
    // -- HasCalendarEntries

    /**
     * One all-day row on the due date. The person and the client
     * are the job's: its lead and its client. Completing the task
     * keeps the row and changes its status.
     */
    public function calendarEntries(): array
    {
        if (!$this->id || $this->isDeleted() || !$this->due_date) {
            return [];
        }

        $window = $this->calendarWindow((string) $this->due_date, null, null);
        if ($window === null) {
            return [];
        }

        $job  = $this->calendarJob();
        $lead = $job ? ((int) $job->assigned_to ?: null) : null;

        return [[
            'entry_key'    => CalendarEntry::entryKey(1),
            'kind'         => CalendarEntry::KIND_TASK,
            'status'       => $this->is_completed ? 'completed' : 'open',
            'user_id'      => $lead,
            'lead_user_id' => $lead,
            'client_id'    => $job ? ((int) $job->client_id ?: null) : null,
            'job_id'       => (int) $this->job_id ?: null,
            'starts_at'    => $window['starts_at'],
            'ends_at'      => $window['ends_at'],
            'all_day'      => $window['all_day'],
            'blocks_time'  => 0,
            'span_day'     => 1,
            'span_days'    => 1,
            'uid'          => CalendarEntry::uid(CalendarEntry::KIND_TASK, (int) $this->id),
        ]];
    }

    /**
     * CalendarReconciler::reconcileMany() calls this before it
     * reconciles a page of tasks, so their jobs come from one query
     * rather than one per task (fifty tasks of one project re-read
     * the same row fifty times on a lead change). findByIds() on the
     * jobs repository is unscoped, as calendarJob() reads: any type,
     * trashed and drafts included, each hydrated to its concrete
     * Service or Project.
     *
     * @param self[] $tasks
     */
    public static function primeCalendarBatch(array $tasks): void
    {
        $ids = [];

        foreach ($tasks as $task) {
            if ($task instanceof self && (int) $task->job_id > 0) {
                $ids[(int) $task->job_id] = true;
            }
        }

        if ($ids === []) {
            return;
        }

        $jobs = [];
        foreach (Project::repo()?->findByIds(array_keys($ids)) ?? [] as $job) {
            if ($job instanceof AbstractJob) {
                $jobs[(int) $job->id] = $job;
            }
        }

        foreach ($tasks as $task) {
            $jobId = $task instanceof self ? (int) $task->job_id : 0;

            if (isset($jobs[$jobId])) {
                $task->calendarJobCache = $jobs[$jobId];
                $task->calendarJobId    = $jobId;
            }
        }
    }

    /**
     * The task's job, Service or Project, trashed or draft
     * included: the calendar's read query hides a row whose job is
     * in the trash or a draft, so the declaration does not.
     * Cached against job_id, which the before fingerprint may swap,
     * and primed for a page by primeCalendarBatch().
     */
    private function calendarJob(): ?AbstractJob
    {
        $jobId = (int) $this->job_id;

        if ($jobId <= 0) {
            return null;
        }

        if ($this->calendarJobCache === null || $this->calendarJobId !== $jobId) {
            $job = Project::findAny($jobId);

            $this->calendarJobCache = $job instanceof AbstractJob ? $job : null;
            $this->calendarJobId    = $jobId;
        }

        return $this->calendarJobCache;
    }

    /**
     * @return static[]
     */
    /** @return static[] */
    public static function findByJob(int $jobId): array
    {
        return static::repo()?->findByJob($jobId) ?? [];
    }

    /**
     * Batch file counts keyed by task ID.
     *
     * @return array<int, int>
     */
    public static function fileCountsByIds(array $taskIds): array
    {
        if (empty($taskIds)) {
            return [];
        }
        $repo = new \TSSG\Works\Repository\FileRepository();
        return $repo->countByOwners(static::class, $taskIds);
    }

    /** Admin edit URL for this task. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-task-edit&id=' . $this->id);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return JobTaskRepository::class;
    }
}
