<?php
// src/Repository/JobTaskRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Database\Tables\JobTable;
use TSSG\Works\Database\Tables\MessageQueueTable;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Repository\Traits\HasOrderedChildren;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for job tasks.
 *
 * Ordered-child CRUD via HasOrderedChildren trait.
 * Custom: upcoming-due lookups for the reminder cron, and the
 * reminding tasks a lead change or a lead's role change converges.
 */
final class JobTaskRepository extends AbstractRepository
{
    use HasOrderedChildren;

    protected string $table = 'tssg_crm_job_tasks';
    protected ?string $modelClass = JobTask::class;

    protected function parentForeignKey(): string
    {
        return 'job_id';
    }

    /** Domain alias for findByParent. */
    public function findByJob(int $jobId): array
    {
        return $this->findByParent($jobId);
    }

    /**
     * Incomplete tasks with due dates approaching within a
     * day range. Used by SendJobReminders cron.
     *
     * @return JobTask[]
     */
    public function findUpcoming(int $days): array
    {
        $today  = current_time('Y-m-d');
        $cutoff = current_datetime()->modify("+{$days} days")->format('Y-m-d');

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('is_completed', 0)
                ->filter('remind', 1)
                ->where('due_date IS NOT NULL')
                ->wherePrepared('due_date >= %s', $today)
                ->wherePrepared('due_date <= %s', $cutoff)
                ->sortBy('due_date', 'ASC')
        );
    }

    /**
     * A job's tasks whose due reminder a change of its lead has to
     * re-address, a page at a time by id: the open ones with a
     * reminder and a due date, and any still holding a pending
     * reminder row (idx_subject), which a reconcile then cancels.
     *
     * @return JobTask[]
     */
    public function findRemindingByJob(int $jobId, int $afterId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('job_id', $jobId)
                ->wherePrepared('id > %d', $afterId)
                ->wherePrepared(
                    '((is_completed = 0 AND remind = 1 AND due_date IS NOT NULL)'
                    . ' OR EXISTS (SELECT 1 FROM %i AS q WHERE q.subject_model = %s'
                    . ' AND q.subject_id = %i.id AND q.status = %s))',
                    MessageQueueTable::tableName(),
                    JobTask::class,
                    $this->table,
                    'pending'
                )
                ->sortBy('id', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * Tasks on the jobs a user leads whose due reminder a change of
     * that user's role has to converge (RoleInstaller), a page at a
     * time by id: open, with a reminder, and due today or later (the
     * reminder fires days before the due date, so one for an earlier
     * date has passed). Jobs of either type, drafts included, as
     * JobTask::resolveTaskAdmin() reads them; a trashed job's tasks
     * remind no one. The jobs are read through idx_assigned.
     *
     * @return JobTask[]
     */
    public function findRemindingLedBy(int $userId, string $today, int $afterId, int $limit): array
    {
        if ($userId <= 0) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('is_completed', 0)
                ->filter('remind', 1)
                ->wherePrepared('due_date >= %s', $today)
                ->wherePrepared(
                    'job_id IN (SELECT j.id FROM %i AS j WHERE j.assigned_to = %d AND j.deleted_at IS NULL)',
                    JobTable::tableName(),
                    $userId
                )
                ->wherePrepared('id > %d', $afterId)
                ->sortBy('id', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * Incomplete tasks on one job in checklist order, capped.
     *
     * @return JobTask[]
     */
    public function findOpenByJob(int $jobId, int $limit = 10): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('job_id', $jobId)
                ->filter('is_completed', 0)
                ->sortBy('sort_order', 'ASC')
                ->limit($limit)
        );
    }
}
