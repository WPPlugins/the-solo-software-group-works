<?php
// src/Handlers/JobTaskHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Service\TaskService;
use TSSG\Works\Handlers\AbstractLineItemHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Job task CRUD and lifecycle actions. Extends
 * AbstractLineItemHandler for save, add, delete, undo-delete,
 * and reorder. Adds toggle, complete, complete_and_notify,
 * send_to_client, and reopen via customRoutes.
 */
final class JobTaskHandler extends AbstractLineItemHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_job_task';
    }

    protected static function actions(): array
    {
        return ['tssg_job_task' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return JobTask::class;
    }

    protected static function parentIdName(): string
    {
        return 'job_id';
    }

    protected static function childIdName(): string
    {
        return 'task_id';
    }

    protected static function maxChildren(): int
    {
        return 500;
    }

    protected static function childLabel(): string
    {
        return 'task';
    }

    protected static function showFinancials(): bool
    {
        return false;
    }

    protected static function rowPlaceholder(): string
    {
        return 'What needs to be done?';
    }

    // -- Domain-specific routes

    protected static function customRoutes(string $actionType): ?array
    {
        return match ($actionType) {
            'toggle'              => self::toggle(),
            'complete'            => self::complete(),
            'complete_and_notify' => self::completeAndNotify(),
            'send_to_client'      => self::sendToClient(),
            'reopen'              => self::reopen(),
            default               => null,
        };
    }

    /**
     * Job task rows use a domain-specific template with
     * completion checkbox, due date, and reminder fields.
     */
    protected static function renderNewRow(object $child): string
    {
        return tssg_works_render_view('admin.modules.job.partials.job-task-row', [
            'task'           => $child,
            'taskFileCounts' => [],
        ]);
    }

    // -- Toggle completion

    private static function toggle(): array
    {
        $taskId = self::requireInt('task_id');
        $task   = self::loadTask($taskId);

        $task->toggleComplete();

        if (!$task->save()) {
            throw new AjaxException('Failed to update task.');
        }

        $job = self::resolveJob($task->job_id);
        if ($job) {
            $userName = self::resolveAdminName();
            $label    = $task->title ?: 'Untitled task';
            $action   = $task->isCompleted() ? JobActivityLog::ACTION_TASK_COMPLETED : JobActivityLog::ACTION_TASK_REOPENED;
            $verb     = $task->isCompleted() ? 'completed' : 'reopened';

            JobActivityLog::recordAdmin(
                $job,
                $action,
                $userName . ' ' . $verb . ' task: ' . $label
            );
        }

        return [
            'task_id'      => $taskId,
            'is_completed' => $task->isCompleted(),
            'completed_at' => $task->completed_at,
            'message'      => $task->isCompleted()
                ? 'Task completed.'
                : 'Task reopened.',
        ];
    }

    // -- Complete (mark only)

    private static function complete(): array
    {
        $taskId = self::requireInt('task_id');
        $task   = self::loadTask($taskId);

        $task->markComplete();

        if (!$task->save()) {
            throw new AjaxException('Failed to complete task.');
        }

        $job = self::resolveJob($task->job_id);
        if ($job) {
            JobActivityLog::recordAdmin(
                $job,
                JobActivityLog::ACTION_TASK_COMPLETED,
                self::resolveAdminName()
                    . ' completed task: '
                    . ($task->title ?: 'Untitled task')
            );
        }

        return [
            'task_id'      => $taskId,
            'is_completed' => true,
            'completed_at' => $task->completed_at,
            'message'      => 'Task marked complete.',
        ];
    }

    // -- Complete and notify client

    private static function completeAndNotify(): array
    {
        $taskId = self::requireInt('task_id');
        $task   = self::loadTask($taskId);

        // A finished task moved its completion stamp and mailed the
        // client again; its row offers Send to client for a second
        // notice (security pass 5, R8a by hand).
        if ($task->isCompleted()) {
            throw new AjaxException('This task is complete already. Use Send to client to send it again.');
        }

        $task->markComplete();
        if (!$task->save()) {
            throw new AjaxException('Failed to complete task.');
        }

        $job = self::resolveJob($task->job_id);
        if (!$job) {
            throw new AjaxException('Parent job not found.', 404);
        }

        $userName = self::resolveAdminName();

        JobActivityLog::recordAdmin(
            $job,
            JobActivityLog::ACTION_TASK_COMPLETED,
            $userName . ' completed task: ' . ($task->title ?: 'Untitled task')
        );

        $notified = TaskService::sendCompleted($task, $job, $userName);

        return [
            'task_id'      => $taskId,
            'is_completed' => true,
            'completed_at' => $task->completed_at,
            'notified'     => $notified,
            'message'      => $notified
                ? 'Task completed and client notified.'
                : 'Task completed. No client linked to notify.',
        ];
    }

    // -- Send completed task to client

    private static function sendToClient(): array
    {
        $taskId = self::requireInt('task_id');
        $task   = self::loadTask($taskId);

        if (!$task->isCompleted()) {
            throw new AjaxException(
                'Task must be completed before sending.'
            );
        }

        $job = self::resolveJob($task->job_id);
        if (!$job) {
            throw new AjaxException('Parent job not found.', 404);
        }

        $notified = TaskService::sendCompleted(
            $task,
            $job,
            self::resolveAdminName()
        );

        if (!$notified) {
            throw new AjaxException('No client linked to this job.');
        }

        return [
            'task_id'     => $taskId,
            'notified_at' => $task->notified_at,
            'message'     => 'Client notified.',
        ];
    }

    // -- Reopen completed task

    private static function reopen(): array
    {
        $taskId = self::requireInt('task_id');
        $task   = self::loadTask($taskId);

        $task->reopen();

        if (!$task->save()) {
            throw new AjaxException('Failed to reopen task.');
        }

        $job = self::resolveJob($task->job_id);
        if ($job) {
            JobActivityLog::recordAdmin(
                $job,
                JobActivityLog::ACTION_TASK_REOPENED,
                self::resolveAdminName()
                    . ' reopened task: '
                    . ($task->title ?: 'Untitled task')
            );
        }

        return [
            'task_id'      => $taskId,
            'is_completed' => false,
            'message'      => 'Task reopened.',
        ];
    }

    private static function resolveJob(int $jobId): Project|Service|null
    {
        return Project::find($jobId) ?? Service::find($jobId);
    }

    /** The task, unless it or its job is in the trash (JobTask::inTrash()). */
    private static function loadTask(int $taskId): JobTask
    {
        $task = JobTask::find($taskId);
        if (!$task || $task->inTrash()) {
            throw new AjaxException('Task not found.', 404);
        }

        return $task;
    }
}
